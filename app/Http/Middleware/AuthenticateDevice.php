<?php

namespace App\Http\Middleware;

use App\Domain\Sales\Services\DeviceService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Autentificarea tabletelor: „Authorization: Bearer <token>”, comparat cu amprenta din bază. Fără sesiune, fără cookie. */
class AuthenticateDevice
{
    public function __construct(private DeviceService $devices)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $throttle = 'dispozitiv-token-gresit:'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttle, 30)) {
            return response()->json(['mesaj' => 'Prea multe încercări. Reîncercați peste un minut.'], 429, ['Retry-After' => 60]);
        }
        $token = (string) $request->bearerToken();
        $device = $token !== '' ? $this->devices->findByToken($token) : null;
        if (! $device) {
            RateLimiter::hit($throttle, 60);

            return response()->json(['mesaj' => 'Dispozitiv neautentificat.', 'revocat' => false], 401);
        }
        if ($device->isRevoked()) {
            return response()->json(['mesaj' => 'Dispozitivul a fost revocat. Activați-l din nou cu un cod generat din panou.', 'revocat' => true], 401);
        }
        if (! $device->last_seen_at || $device->last_seen_at->lt(now()->subMinute())) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }
        $request->attributes->set('dispozitiv', $device);

        return $next($request);
    }
}
