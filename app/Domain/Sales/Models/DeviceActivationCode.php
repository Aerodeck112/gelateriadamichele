<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/** Cod de activare de unică folosință, cu durată scurtă; se păstrează doar amprenta lui. */
class DeviceActivationCode extends Model
{
    protected $guarded = [];
    protected $hidden = ['code_hash'];
    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];

    public function cashRegister()
    {
        return $this->belongsTo(CashRegister::class);
    }
}
