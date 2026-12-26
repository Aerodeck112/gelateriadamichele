<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class PluMapping extends Model
{
    protected $guarded = [];
    public $timestamps = false;

    public function item()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Item::class);
    }
}
