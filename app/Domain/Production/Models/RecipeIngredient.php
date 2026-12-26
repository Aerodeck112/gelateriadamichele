<?php

namespace App\Domain\Production\Models;

use Illuminate\Database\Eloquent\Model;

class RecipeIngredient extends Model
{
    protected $guarded = [];
    public $timestamps = false;

    public function item()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Item::class);
    }

    public function unit()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Unit::class);
    }
}
