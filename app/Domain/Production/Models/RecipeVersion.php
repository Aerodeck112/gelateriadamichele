<?php

namespace App\Domain\Production\Models;

use Illuminate\Database\Eloquent\Model;

class RecipeVersion extends Model
{
    protected $guarded = [];
    protected $casts = ['allergens' => 'array'];

    public function ingredients()
    {
        return $this->hasMany(\App\Domain\Production\Models\RecipeIngredient::class);
    }

    public function recipe()
    {
        return $this->belongsTo(\App\Domain\Production\Models\Recipe::class);
    }
}
