<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Rolurile care cer 2FA nu pot folosi panoul până la activarea și verificarea celui de-al doilea factor. */
class EnsureTwoFactor
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user->active) {
            auth()->logout();

            return redirect()->route('admin.login');
        }
        if ($user->hasTwoFactor() && ! $request->session()->get('2fa_passed')) {
            return redirect()->route('admin.2fa.challenge');
        }
        if (! $user->hasTwoFactor() && $user->requiresTwoFactor()) {
            return redirect()->route('admin.2fa.setup');
        }

        return $next($request);
    }
}
