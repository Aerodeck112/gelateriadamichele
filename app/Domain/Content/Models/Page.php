<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    protected $guarded = [];
    protected $casts = ['locally_edited' => 'boolean'];

    public function versions()
    {
        return $this->hasMany(\App\Domain\Content\Models\PageVersion::class);
    }

    public function published()
    {
        return $this->belongsTo(\App\Domain\Content\Models\PageVersion::class, 'published_version_id');
    }
}
