<?php

namespace App\Domain\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class StockDocumentLine extends Model
{
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['expires_on' => 'date'];

    public function item()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Item::class);
    }

    public function lot()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Lot::class);
    }

    public function unit()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Unit::class);
    }
}
