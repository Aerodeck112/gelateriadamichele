<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class CashRegister extends Model
{
    protected $guarded = [];

    public function location()
    {
        return $this->belongsTo(\App\Domain\Locations\Models\Location::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Warehouse::class);
    }
}
