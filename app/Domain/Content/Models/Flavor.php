<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;

class Flavor extends Model
{
    protected $guarded = [];
    protected $casts = ['labels' => 'array', 'allergens' => 'array', 'allergens_verified' => 'boolean'];

    public function media()
    {
        return $this->belongsTo(\App\Domain\Content\Models\Media::class);
    }
}
