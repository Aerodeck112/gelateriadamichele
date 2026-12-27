<?php

namespace App\Domain\Sales\Services;

/**
 * Pachetul APK semnat al aplicației de pe tablete. Se păstrează în storage/app/aplicatie (în afara Git și a pachetului de instalare)
 * și se servește public la /aplicatie/gdm-casa.apk, de unde îl descarcă tableta la provizionare.
 */
class AppPackage
{
    public const FILE = 'gdm-casa.apk';
    public const COMPONENT = 'ro.gelateriadamichele.casa/.AdminReceiver';
    public const MAX_BYTES = 150 * 1024 * 1024;

    public static function path(): string
    {
        return storage_path('app/aplicatie/'.self::FILE);
    }

    public static function url(): string
    {
        return rtrim((string) config('app.url'), '/').'/aplicatie/'.self::FILE;
    }

    /** @return array{versiune:?string, marime:int, sha256:string, checksum:string, incarcat_la:?string}|null */
    public static function info(): ?array
    {
        if (! is_file(self::path())) {
            return null;
        }
        $meta = json_decode((string) @file_get_contents(self::path().'.json'), true) ?: [];
        if (($meta['marime'] ?? null) !== filesize(self::path()) || empty($meta['sha256'])) {
            $meta = self::describe($meta['versiune'] ?? null); // fișier înlocuit manual pe server: recalculează
        }

        return $meta + ['checksum' => self::checksum($meta['sha256'])];
    }

    /** Suma de control cerută de Android la provizionare: SHA-256 al fișierului, base64 „URL-safe”, fără completare. */
    public static function checksum(string $sha256Hex): string
    {
        return rtrim(strtr(base64_encode(hex2bin($sha256Hex)), '+/', '-_'), '=');
    }

    /** Verifică dacă fișierul este un APK (arhivă ZIP cu AndroidManifest.xml și cod). Întoarce mesajul de eroare sau null. */
    public static function validate(string $file): ?string
    {
        if (filesize($file) > self::MAX_BYTES) {
            return 'Fișierul depășește limita de '.(self::MAX_BYTES / 1048576).' MB.';
        }
        if (file_get_contents($file, false, null, 0, 4) !== "PK\x03\x04") {
            return 'Fișierul nu este un pachet APK (nu este o arhivă ZIP).';
        }
        $zip = new \ZipArchive;
        if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
            return 'Arhiva APK nu poate fi citită.';
        }
        $ok = $zip->locateName('AndroidManifest.xml') !== false && $zip->locateName('classes.dex') !== false;
        $zip->close();

        return $ok ? null : 'Arhiva nu conține AndroidManifest.xml și classes.dex, deci nu este un APK.';
    }

    public static function store(string $file, ?string $version): array
    {
        $dir = dirname(self::path());
        is_dir($dir) || mkdir($dir, 0750, true);
        if (! copy($file, self::path().'.tmp') || ! rename(self::path().'.tmp', self::path())) {
            throw new \RuntimeException('APK-ul nu a putut fi salvat.');
        }

        return self::describe($version);
    }

    private static function describe(?string $version): array
    {
        $meta = ['versiune' => $version, 'marime' => filesize(self::path()), 'sha256' => hash_file('sha256', self::path()), 'incarcat_la' => now()->toIso8601String()];
        @file_put_contents(self::path().'.json', json_encode($meta));

        return $meta;
    }

    /** Conținutul codului QR de provizionare Android Enterprise (dispozitiv dedicat). Null dacă nu există APK. */
    public static function provisioningPayload(string $code): ?string
    {
        if (! ($info = self::info())) {
            return null;
        }

        return json_encode([
            'android.app.extra.PROVISIONING_DEVICE_ADMIN_COMPONENT_NAME' => self::COMPONENT,
            'android.app.extra.PROVISIONING_DEVICE_ADMIN_PACKAGE_DOWNLOAD_LOCATION' => self::url(),
            'android.app.extra.PROVISIONING_DEVICE_ADMIN_PACKAGE_CHECKSUM' => $info['checksum'],
            'android.app.extra.PROVISIONING_LEAVE_ALL_SYSTEM_APPS_ENABLED' => false,
            'android.app.extra.PROVISIONING_ADMIN_EXTRAS_BUNDLE' => ['server' => rtrim((string) config('app.url'), '/'), 'cod' => $code],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function qrSvg(string $payload): string
    {
        $renderer = new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(360, 2), new \BaconQrCode\Renderer\Image\SvgImageBackEnd);

        return preg_replace('/^<\?xml[^>]*\?>\s*/', '', (new \BaconQrCode\Writer($renderer))->writeString($payload));
    }
}
