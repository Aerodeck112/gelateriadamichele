<?php

namespace App\Domain\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    protected $guarded = [];

    public function location()
    {
        return $this->belongsTo(\App\Domain\Locations\Models\Location::class);
    }
}
