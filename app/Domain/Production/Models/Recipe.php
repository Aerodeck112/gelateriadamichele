<?php

namespace App\Domain\Production\Models;

use Illuminate\Database\Eloquent\Model;

class Recipe extends Model
{
    protected $guarded = [];

    public function versions()
    {
        return $this->hasMany(\App\Domain\Production\Models\RecipeVersion::class);
    }

    public function item()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Item::class);
    }
}
