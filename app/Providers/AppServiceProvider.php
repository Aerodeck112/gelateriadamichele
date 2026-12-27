<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        \Illuminate\Auth\Notifications\ResetPassword::createUrlUsing(
            fn ($user, string $token) => route('admin.password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()])
        );
        // Tabletele: activarea este limitată strict pe adresă IP; restul apelurilor, pe dispozitiv.
        RateLimiter::for('dispozitiv-activare', fn (Request $r) => Limit::perMinute(6)->by('activare:'.$r->ip()));
        RateLimiter::for('dispozitiv', fn (Request $r) => Limit::perMinute(300)->by('dispozitiv:'.($r->attributes->get('dispozitiv')?->id ?? $r->ip())));
    }
}
