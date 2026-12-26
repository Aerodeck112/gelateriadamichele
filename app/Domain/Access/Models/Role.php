<?php

namespace App\Domain\Access\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    protected $guarded = [];
    protected $casts = ['requires_2fa' => 'boolean'];

    public function permissions()
    {
        return $this->hasMany(\App\Domain\Access\Models\RolePermission::class);
    }
}
