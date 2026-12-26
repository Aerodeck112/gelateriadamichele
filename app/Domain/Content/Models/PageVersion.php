<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;

class PageVersion extends Model
{
    protected $guarded = [];
    protected $casts = ['content' => 'array', 'publish_at' => 'datetime'];

    public function page()
    {
        return $this->belongsTo(\App\Domain\Content\Models\Page::class);
    }
}
