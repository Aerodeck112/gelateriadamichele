<?php

namespace App\Domain\Crm\Models;

use Illuminate\Database\Eloquent\Model;

class InquiryActivity extends Model
{
    protected $guarded = [];
    public $timestamps = false;
    protected $casts = ['created_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class);
    }
}
