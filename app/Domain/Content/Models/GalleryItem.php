<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;

class GalleryItem extends Model
{
    protected $guarded = [];
    public $timestamps = false;

    public function media()
    {
        return $this->belongsTo(\App\Domain\Content\Models\Media::class);
    }
}
