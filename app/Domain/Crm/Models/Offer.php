<?php

namespace App\Domain\Crm\Models;

use Illuminate\Database\Eloquent\Model;

class Offer extends Model
{
    protected $guarded = [];
    protected $casts = ['lines' => 'array', 'valid_until' => 'date'];

    public function inquiry()
    {
        return $this->belongsTo(\App\Domain\Crm\Models\Inquiry::class);
    }
}
