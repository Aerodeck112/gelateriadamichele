<?php

namespace App\Domain\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    protected $guarded = [];
    protected $casts = ['allergens' => 'array', 'allergens_verified' => 'boolean'];

    public function baseUnit()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Unit::class, 'base_unit_id');
    }

    public function conversions()
    {
        return $this->hasMany(\App\Domain\Inventory\Models\ItemUnitConversion::class);
    }
}
