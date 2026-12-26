<?php

namespace App\Domain\Production\Models;

use Illuminate\Database\Eloquent\Model;

class ProductionOrder extends Model
{
    protected $guarded = [];
    protected $casts = ['production_date' => 'date', 'expires_on' => 'date'];

    public function consumptions()
    {
        return $this->hasMany(\App\Domain\Production\Models\ProductionConsumption::class);
    }

    public function item()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Item::class);
    }

    public function lot()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Lot::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Warehouse::class);
    }
}
