<?php

namespace App\Domain\Access\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];
}
