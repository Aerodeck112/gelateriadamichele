<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/** Bon raportat de tabletă, după ce a fost emis de aparatul fiscal. */
class DeviceSale extends Model
{
    protected $guarded = [];
    protected $casts = ['issued_at' => 'datetime', 'fiscal_date' => 'date', 'warnings' => 'array'];

    public function lines()
    {
        return $this->hasMany(SalesLine::class);
    }

    public function cashRegister()
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function device()
    {
        return $this->belongsTo(Device::class);
    }
}
