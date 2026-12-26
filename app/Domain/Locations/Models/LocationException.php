<?php

namespace App\Domain\Locations\Models;

use Illuminate\Database\Eloquent\Model;

class LocationException extends Model
{
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['closed' => 'boolean', 'date' => 'date'];
}
