<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class PluMapping extends Model
{
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['active' => 'boolean'];
    protected $attributes = ['sort' => 0, 'active' => true];

    public function item()
    {
        return $this->belongsTo(\App\Domain\Inventory\Models\Item::class);
    }
}
