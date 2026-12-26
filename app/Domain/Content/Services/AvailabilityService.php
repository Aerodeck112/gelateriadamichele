<?php

namespace App\Domain\Content\Services;

use App\Domain\Content\Models\AvailabilityDay;
use App\Domain\Content\Models\Flavor;
use App\Domain\Locations\Models\Location;
use Carbon\CarbonImmutable;

/**
 * „Ce găsești azi?” — disponibilitate publicată manual pe zi și punct.
 * Valabilă doar în ziua pentru care a fost publicată; altfel se afișează catalogul general, fără promisiuni de stoc.
 */
class AvailabilityService
{
    /** @return array{fresh: bool, updated_at: ?CarbonImmutable, flavors: \Illuminate\Support\Collection} */
    public function forLocation(Location $location, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone('Europe/Bucharest');
        $day = AvailabilityDay::where('location_id', $location->id)->whereDate('date', $now->toDateString())->first();
        $catalog = Flavor::where('status', 'publicat')->with('media')->orderBy('sort')->get();
        if (! $day) {
            return ['fresh' => false, 'updated_at' => null, 'flavors' => $catalog];
        }

        return [
            'fresh' => true,
            'updated_at' => CarbonImmutable::parse($day->updated_at)->setTimezone('Europe/Bucharest'),
            'flavors' => $catalog->whereIn('id', $day->flavor_ids)->values(),
        ];
    }

    public function publish(Location $location, array $flavorIds, ?int $userId, ?CarbonImmutable $now = null): AvailabilityDay
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone('Europe/Bucharest');
        $valid = Flavor::where('status', 'publicat')->whereIn('id', $flavorIds)->pluck('id')->all();
        $day = AvailabilityDay::updateOrCreate(
            ['location_id' => $location->id, 'date' => $now->toDateString()],
            ['flavor_ids' => array_values($valid), 'updated_by' => $userId]
        );
        $day->touch();

        return $day;
    }
}
