<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;

class Media extends Model
{
    protected $guarded = [];
    protected $table = 'media';
    protected $casts = ['variants' => 'array', 'needs_review' => 'boolean'];

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }

    /** Adresa celei mai mici variante afișabile (pentru miniaturi în panou); null dacă fișierul nu este imagine. */
    public function thumbUrl(): ?string
    {
        if (! $this->isImage()) {
            return null;
        }
        $v = collect($this->variants ?? [])->whereIn('format', ['webp', 'jpg'])->sortBy('w')->first();

        return \App\Domain\Content\Services\MediaService::url($v['path'] ?? $this->path);
    }
}
