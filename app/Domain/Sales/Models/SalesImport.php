<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class SalesImport extends Model
{
    protected $guarded = [];

    public function lines()
    {
        return $this->hasMany(\App\Domain\Sales\Models\SalesLine::class);
    }

    public function cashRegister()
    {
        return $this->belongsTo(\App\Domain\Sales\Models\CashRegister::class);
    }
}
