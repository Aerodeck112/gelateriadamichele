<?php

namespace App\Domain\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class StockDocument extends Model
{
    protected $guarded = [];
    protected $casts = ['doc_date' => 'date', 'confirmed_at' => 'datetime', 'received_at' => 'datetime'];

    public function lines()
    {
        return $this->hasMany(\App\Domain\Inventory\Models\StockDocumentLine::class);
    }

    public function movements()
    {
        return $this->hasMany(\App\Domain\Inventory\Models\StockMovement::class);
    }

    public function warehouse()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Warehouse::class);
    }

    public function destWarehouse()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Warehouse::class, 'dest_warehouse_id');
    }

    public function reversal()
    {
        return $this->hasOne(\App\Domain\Inventory\Models\StockDocument::class, 'reverses_id');
    }
}
