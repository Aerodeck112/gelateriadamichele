<?php

namespace App\Domain\Production\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionConsumption extends Model
{
    protected $guarded = [];
    public $timestamps = false;

    public function lot()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Lot::class);
    }

    public function item()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Item::class);
    }
}
