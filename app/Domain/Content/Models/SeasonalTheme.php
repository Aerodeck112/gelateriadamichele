<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;

class SeasonalTheme extends Model
{
    protected $guarded = [];
    protected $casts = ['settings' => 'array', 'approved' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date'];
}
