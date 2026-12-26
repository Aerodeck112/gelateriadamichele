<?php

namespace App\Domain\Crm\Models;

use Illuminate\Database\Eloquent\Model;

class Inquiry extends Model
{
    protected $guarded = [];
    protected $casts = ['event_date' => 'date', 'due_on' => 'date', 'marketing_consent' => 'boolean', 'notification_next_at' => 'datetime', 'anonymized_at' => 'datetime'];

    public function customer()
    {
        return $this->belongsTo(\App\Domain\Crm\Models\Customer::class);
    }

    public function activities()
    {
        return $this->hasMany(\App\Domain\Crm\Models\InquiryActivity::class);
    }

    public function offers()
    {
        return $this->hasMany(\App\Domain\Crm\Models\Offer::class);
    }

    public function assignee()
    {
        return $this->belongsTo(\App\Models\User::class, 'assigned_to');
    }

    public function location()
    {
        return $this->belongsTo(\App\Domain\Locations\Models\Location::class);
    }
}
