<?php

namespace App\Domain\Locations\Services;

use App\Domain\Locations\Models\Location;
use Carbon\CarbonImmutable;

/**
 * „Deschis acum” în Europe/Bucharest. Prioritate: inactiv → în afara sezonului → excepție pe dată → program săptămânal.
 * Fără program confirmat nu se afirmă nimic: „Verifică programul”.
 */
class OpeningHours
{
    public const TZ = 'Europe/Bucharest';

    /** @return array{state: string, label: string, changes_at: ?CarbonImmutable} state: deschis|inchis|verifica */
    public function status(Location $location, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(self::TZ);
        if ($location->commercial_status === 'inactiv') {
            return $this->out('inchis', 'Punct închis', null);
        }
        if ($location->season_start && $location->season_end && ! $this->inSeason($location, $now)) {
            return $this->out('inchis', 'Închis în afara sezonului', null);
        }
        // Excepțiile (închideri speciale, program de sărbători) au prioritate și sunt informații confirmate explicit.
        // Se verifică și ziua precedentă, pentru intervale care trec de miezul nopții.
        foreach ([$now->subDay(), $now] as $i => $day) {
            $ex = $location->exceptions->first(fn ($e) => $e->date->isSameDay($day));
            if ($ex && ($i === 1 || (! $ex->closed && $ex->closes <= $ex->opens))) {
                if ($ex->closed) {
                    return $this->out('inchis', $ex->note ?: 'Închis astăzi', null);
                }
                $window = $this->window($day, $ex->opens, $ex->closes);
                if ($now->betweenIncluded($window[0], $window[1]->subSecond())) {
                    return $this->out('deschis', 'Deschis acum · până la '.$window[1]->format('H:i'), $window[1]);
                }
                if ($i === 1) {
                    return $this->out('inchis', $now->lt($window[0]) ? 'Deschide la '.$window[0]->format('H:i') : 'Închis acum', $now->lt($window[0]) ? $window[0] : null);
                }
            }
        }
        if (! $location->schedule_confirmed || $location->commercial_status !== 'activ') {
            return $this->out('verifica', 'Verifică programul', null);
        }
        foreach ([$now->subDay(), $now] as $i => $day) {
            $h = $location->hours->firstWhere('weekday', $day->isoWeekday());
            if (! $h || $h->closed || ! $h->opens || ! $h->closes) {
                continue;
            }
            $window = $this->window($day, $h->opens, $h->closes);
            if ($i === 0 && $window[1]->isSameDay($day)) {
                continue;
            }
            if ($now->betweenIncluded($window[0], $window[1]->subSecond())) {
                return $this->out('deschis', 'Deschis acum · până la '.$window[1]->format('H:i'), $window[1]);
            }
            if ($i === 1 && $now->lt($window[0])) {
                return $this->out('inchis', 'Deschide la '.$window[0]->format('H:i'), $window[0]);
            }
        }

        return $this->out('inchis', 'Închis acum', null);
    }

    /** Momentul la care starea afișată se poate schimba — folosit pentru expirarea cache-ului public. */
    public function nextChange(Location $location, ?CarbonImmutable $now = null): CarbonImmutable
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(self::TZ);

        return $this->status($location, $now)['changes_at'] ?? $now->addDay()->startOfDay();
    }

    private function inSeason(Location $l, CarbonImmutable $now): bool
    {
        $md = $now->format('md');
        [$s, $e] = [$l->season_start->format('md'), $l->season_end->format('md')];

        return $s <= $e ? ($md >= $s && $md <= $e) : ($md >= $s || $md <= $e);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function window(CarbonImmutable $day, string $opens, string $closes): array
    {
        $o = $day->setTimeFromTimeString($opens);
        $c = $day->setTimeFromTimeString($closes);

        return [$o, $c->lte($o) ? $c->addDay() : $c];
    }

    private function out(string $state, string $label, ?CarbonImmutable $at): array
    {
        return ['state' => $state, 'label' => $label, 'changes_at' => $at];
    }
}
