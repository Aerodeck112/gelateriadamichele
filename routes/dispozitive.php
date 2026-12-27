<?php

use App\Http\Controllers\Api\DeviceApiController;
use Illuminate\Support\Facades\Route;

// API-ul tabletelor Android: fără sesiune și fără cookie. Contractul: docs/api-dispozitive.md.
Route::prefix('api/dispozitiv')->controller(DeviceApiController::class)->group(function () {
    Route::post('activare', 'activate')->middleware('throttle:dispozitiv-activare');
    Route::middleware(['dispozitiv', 'throttle:dispozitiv'])->group(function () {
        Route::get('catalog', 'catalog');
        Route::post('vanzari', 'sale');
        Route::post('rapoarte-z', 'zReport');
        Route::post('puls', 'heartbeat');
    });
});

// Pachetul aplicației, descărcat de tabletă la provizionare (fără autentificare: tableta abia resetată nu are încă token).
Route::get('aplicatie/gdm-casa.apk', [DeviceApiController::class, 'apk'])->middleware('throttle:30,1');
