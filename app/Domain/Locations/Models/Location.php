<?php

namespace App\Domain\Locations\Models;

use Illuminate\Database\Eloquent\Model;

class Location extends Model
{
    protected $guarded = [];
    protected $casts = ['coordinates_verified' => 'boolean', 'schedule_confirmed' => 'boolean', 'season_start' => 'date', 'season_end' => 'date'];

    public function hours()
    {
        return $this->hasMany(\App\Domain\Locations\Models\LocationHour::class);
    }

    public function exceptions()
    {
        return $this->hasMany(\App\Domain\Locations\Models\LocationException::class);
    }

    public function warehouses()
    {
        return $this->hasMany(\App\Domain\Inventory\Models\Warehouse::class);
    }

    public function media()
    {
        return $this->belongsToMany(\App\Domain\Content\Models\Media::class, 'location_media')->withPivot('sort')->orderBy('location_media.sort');
    }
}
