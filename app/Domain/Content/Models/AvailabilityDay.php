<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;

class AvailabilityDay extends Model
{
    protected $guarded = [];
    protected $casts = ['flavor_ids' => 'array', 'date' => 'date'];

    public function location()
    {
        return $this->belongsTo(\App\Domain\Locations\Models\Location::class);
    }
}
