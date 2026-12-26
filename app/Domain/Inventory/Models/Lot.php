<?php

namespace App\Domain\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class Lot extends Model
{
    protected $guarded = [];
    protected $casts = ['expires_on' => 'date', 'cost_estimated' => 'boolean'];

    public function item()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Item::class);
    }
}
