<?php

namespace App\Domain\Crm\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $guarded = [];
    protected $casts = ['marketing_consent' => 'boolean', 'marketing_consent_at' => 'datetime', 'anonymized_at' => 'datetime'];

    public function inquiries()
    {
        return $this->hasMany(\App\Domain\Crm\Models\Inquiry::class);
    }
}
