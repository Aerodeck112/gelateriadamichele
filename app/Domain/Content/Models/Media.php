<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;

class Media extends Model
{
    protected $guarded = [];
    protected $table = 'media';
    protected $casts = ['variants' => 'array', 'needs_review' => 'boolean'];
}
