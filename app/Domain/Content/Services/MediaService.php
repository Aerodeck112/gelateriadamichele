<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Models\Media;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Bibliotecă media. Originalul se păstrează neschimbat; se generează variante WebP (și AVIF dacă serverul îl suportă)
 * plus o variantă JPEG de rezervă. Fișierele sunt adresate prin SHA-256, deci același fișier nu se stochează de două ori.
 */
class MediaService
{
    public const WIDTHS = [320, 480, 960, 1600];
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif',
        'image/svg+xml' => 'svg', 'application/pdf' => 'pdf', 'video/mp4' => 'mp4', 'video/webm' => 'webm'];

    public function store(string $absolutePath, ?string $originalName = null, array $meta = []): Media
    {
        $sha = hash_file('sha256', $absolutePath);
        if ($existing = Media::where('sha256', $sha)->first()) {
            return $existing;
        }
        // Tipul real se stabilește din conținut, nu din extensie sau din antetul trimis de client.
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($absolutePath);
        if ($mime === 'text/plain' || $mime === 'text/html' || $mime === 'text/xml') {
            $head = file_get_contents($absolutePath, false, null, 0, 600);
            $mime = preg_match('/<svg[\s>]/i', $head) ? 'image/svg+xml' : $mime;
        }
        $ext = self::TYPES[$mime] ?? throw new RuntimeException("Tip de fișier nepermis: {$mime}.");
        if ($ext === 'svg' && preg_match('/<script|on\w+\s*=|javascript:|<foreignObject/i', file_get_contents($absolutePath))) {
            throw new RuntimeException('Fișierul SVG conține cod activ și a fost refuzat.');
        }
        $dir = substr($sha, 0, 2);
        $path = "{$dir}/{$sha}.{$ext}";
        $disk = Storage::disk('media');
        $disk->put($path, fopen($absolutePath, 'r'));

        [$w, $h, $variants] = [null, null, []];
        if (in_array($ext, ['jpg', 'png', 'webp', 'gif'], true)) {
            $info = @getimagesize($absolutePath);
            if (! $info) {
                $disk->delete($path);
                throw new RuntimeException('Imaginea nu poate fi decodată (fișier corupt).');
            }
            [$w, $h] = $info;
            $variants = $this->variants($absolutePath, $ext, $dir, $sha, $w, $h);
        }

        return Media::create($meta + [
            'path' => $path, 'original_name' => $originalName, 'mime' => $mime, 'bytes' => filesize($absolutePath),
            'width' => $w, 'height' => $h, 'sha256' => $sha, 'variants' => $variants,
        ]);
    }

    private function variants(string $file, string $ext, string $dir, string $sha, int $w, int $h): array
    {
        if ($w * $h > 60_000_000) {
            return []; // prea mare pentru memoria unui hosting partajat; se servește originalul
        }
        $src = match ($ext) {
            'jpg' => @imagecreatefromjpeg($file), 'png' => @imagecreatefrompng($file), 'webp' => @imagecreatefromwebp($file), default => null,
        };
        if (! $src) {
            return [];
        }
        if ($ext === 'jpg' && function_exists('exif_read_data')) {
            $o = @exif_read_data($file)['Orientation'] ?? 1;
            $src = match ($o) { 3 => imagerotate($src, 180, 0), 6 => imagerotate($src, -90, 0), 8 => imagerotate($src, 90, 0), default => $src };
            [$w, $h] = [imagesx($src), imagesy($src)];
        }
        $out = [];
        $disk = Storage::disk('media');
        foreach (array_unique([...array_filter(self::WIDTHS, fn ($x) => $x < $w), min($w, 2400)]) as $tw) {
            $th = (int) round($h * $tw / $w);
            $img = imagecreatetruecolor($tw, $th);
            imagealphablending($img, false);
            imagesavealpha($img, true);
            imagecopyresampled($img, $src, 0, 0, 0, 0, $tw, $th, $w, $h);
            $formats = ['webp' => fn ($i, $p) => imagewebp($i, $p, 74)];
            if (function_exists('imageavif')) {
                $formats['avif'] = fn ($i, $p) => imageavif($i, $p, 55);
            }
            if ($ext !== 'png') {
                $formats['jpg'] = fn ($i, $p) => imagejpeg($i, $p, 80);
            }
            foreach ($formats as $fmt => $write) {
                $tmp = tempnam(sys_get_temp_dir(), 'gdm');
                if (@$write($img, $tmp) && filesize($tmp) > 0) {
                    $rel = "{$dir}/{$sha}-{$tw}.{$fmt}";
                    $disk->put($rel, fopen($tmp, 'r'));
                    $out[] = ['w' => $tw, 'h' => $th, 'format' => $fmt, 'path' => $rel];
                }
                @unlink($tmp);
            }
        }

        return $out;
    }

    public static function url(string $path): string
    {
        return Storage::disk('media')->url($path);
    }
}
