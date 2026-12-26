<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Content\Models\Flavor;
use App\Domain\Content\Services\AvailabilityService;
use App\Domain\Content\Services\PageService;
use App\Domain\Locations\Models\Location;
use App\Domain\Locations\Services\OpeningHours;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class LocationOpsController extends Controller
{
    public function hours(Request $request, Location $location, OpeningHours $hours)
    {
        abort_unless($request->user()->allows('locatii.vede', $location->id), 403);

        return view('admin.misc.hours', ['location' => $location->load('hours', 'exceptions'), 'status' => $hours->status($location)]);
    }

    public function saveHours(Request $request, Location $location)
    {
        abort_unless($request->user()->allows('locatii.editeaza', $location->id), 403);
        $data = $request->validate([
            'hours' => 'array', 'hours.*.opens' => 'nullable|date_format:H:i', 'hours.*.closes' => 'nullable|date_format:H:i',
            'exception.date' => 'nullable|date', 'exception.opens' => 'nullable|date_format:H:i', 'exception.closes' => 'nullable|date_format:H:i|required_with:exception.opens',
            'exception.note' => 'nullable|string|max:255', 'remove_exception' => 'nullable|integer',
        ]);
        foreach ($data['hours'] ?? [] as $day => $h) {
            if ($day < 1 || $day > 7) {
                continue;
            }
            $closed = $request->boolean("hours.$day.closed") || empty($h['opens']) || empty($h['closes']);
            $location->hours()->updateOrCreate(['weekday' => $day], ['closed' => $closed, 'opens' => $closed ? null : $h['opens'], 'closes' => $closed ? null : $h['closes']]);
        }
        if (! empty($data['exception']['date'])) {
            $e = $data['exception'];
            $location->exceptions()->updateOrCreate(['date' => $e['date']], ['closed' => empty($e['opens']), 'opens' => $e['opens'] ?? null, 'closes' => $e['closes'] ?? null, 'note' => $e['note'] ?? null]);
        }
        if (! empty($data['remove_exception'])) {
            $location->exceptions()->whereKey($data['remove_exception'])->delete();
        }
        Audit::log('locatie.program', $location, $data, $location->id);
        PageService::flushPublicCache();

        return back()->with('status', 'Program salvat.');
    }

    public function availability(Request $request, AvailabilityService $service)
    {
        $ids = $request->user()->locationScope('disponibilitate.vede');
        $locations = Location::when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?: [0]))->orderBy('sort')->get();
        $location = $locations->firstWhere('id', (int) $request->query('location')) ?? $locations->first();

        return view('admin.misc.availability', [
            'locations' => $locations, 'location' => $location, 'flavors' => Flavor::where('status', 'publicat')->orderBy('sort')->get(),
            'current' => $location ? $service->forLocation($location) : null,
        ]);
    }

    public function saveAvailability(Request $request, Location $location, AvailabilityService $service)
    {
        abort_unless($request->user()->allows('disponibilitate.editeaza', $location->id), 403);
        $ids = $request->validate(['flavors' => 'array', 'flavors.*' => 'integer'])['flavors'] ?? [];
        $day = $service->publish($location, $ids, $request->user()->id);
        Audit::log('disponibilitate.publicata', $day, ['flavors' => $day->flavor_ids], $location->id);
        PageService::flushPublicCache();

        return back()->with('status', 'Disponibilitatea de azi a fost publicată pentru '.$location->name.'.');
    }
}
