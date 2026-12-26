<?php

namespace App\Domain\Inventory\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Registru imuabil: mișcările validate nu se editează și nu se șterg; corecția se face prin stornare. */
class StockMovement extends Model
{
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['moved_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Mișcările de stoc validate nu pot fi modificate.'));
        static::deleting(fn () => throw new LogicException('Mișcările de stoc validate nu pot fi șterse.'));
    }

    public function lot()
    {
        return $this->belongsTo(Lot::class);
    }

    public function document()
    {
        return $this->belongsTo(StockDocument::class, 'stock_document_id');
    }
}
