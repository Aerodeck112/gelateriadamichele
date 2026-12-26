<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Verificare pe server a permisiunii pentru rută. Restricția pe locație se verifică suplimentar în controller, pe înregistrare. */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permission)
    {
        abort_unless($request->user()?->allows($permission), 403, 'Nu aveți permisiunea necesară.');

        return $next($request);
    }
}
