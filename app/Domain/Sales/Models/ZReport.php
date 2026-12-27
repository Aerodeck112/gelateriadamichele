<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class ZReport extends Model
{
    protected $guarded = [];
    protected $casts = ['fiscal_date' => 'date', 'vat_breakdown' => 'array'];

    public function cashRegister()
    {
        return $this->belongsTo(\App\Domain\Sales\Models\CashRegister::class);
    }
}
