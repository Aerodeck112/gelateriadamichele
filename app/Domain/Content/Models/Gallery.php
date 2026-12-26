<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;

class Gallery extends Model
{
    protected $guarded = [];

    public function items()
    {
        return $this->hasMany(\App\Domain\Content\Models\GalleryItem::class);
    }
}
