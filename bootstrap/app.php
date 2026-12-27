<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            require base_path('routes/dispozitive.php'); // înaintea site-ului public, care are rută de rezervă
            require base_path('routes/web.php');
            \Illuminate\Support\Facades\Route::middleware('web')->prefix('admin')->name('admin.')->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->group('public', [\App\Http\Middleware\PublicCache::class, \Illuminate\Routing\Middleware\SubstituteBindings::class]);
        $middleware->alias([
            'permission' => \App\Http\Middleware\RequirePermission::class,
            '2fa' => \App\Http\Middleware\EnsureTwoFactor::class,
            'dispozitiv' => \App\Http\Middleware\AuthenticateDevice::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // API-ul tabletelor răspunde mereu JSON, cu mesaje în română sub cheia „mesaj”.
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('api/dispozitiv/*')) {
                return null;
            }
            if ($e instanceof \Illuminate\Validation\ValidationException) {
                return response()->json(['mesaj' => 'Datele trimise nu sunt valide.', 'erori' => $e->errors()], 422);
            }
            $status = $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $e->getStatusCode() : 500;
            if ($status === 500 && config('app.debug')) {
                return null;
            }
            $mesaj = [404 => 'Adresă inexistentă.', 405 => 'Metodă nepermisă.', 429 => 'Prea multe cereri. Reîncercați peste un minut.', 503 => 'Serverul este în mentenanță. Reîncercați mai târziu.'][$status] ?? 'Eroare internă. Reîncercați mai târziu.';

            return response()->json(['mesaj' => $mesaj], $status, $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $e->getHeaders() : []);
        });
    })->create();
