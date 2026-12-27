<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

/** Tabletă Android asociată unei case de marcat. Tokenul există doar ca amprentă SHA-256. */
class Device extends Model
{
    protected $guarded = [];
    protected $hidden = ['token_hash'];
    protected $casts = ['activated_at' => 'datetime', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime', 'last_status' => 'array'];

    public function cashRegister()
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
