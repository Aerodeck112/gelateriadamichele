<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;

class SalesLine extends Model
{
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['fiscal_date' => 'date', 'stock_pending' => 'boolean'];
}
