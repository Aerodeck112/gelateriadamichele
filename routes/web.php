<?php

use App\Http\Controllers\Site\FormController;
use App\Http\Controllers\Site\SiteController;
use Illuminate\Support\Facades\Route;

// Formularele au nevoie de sesiune (CSRF); restul site-ului public este fără stare și se poate pune în cache.
Route::middleware('web')->group(function () {
    Route::get('contact', [FormController::class, 'show']);
    Route::post('contact', [FormController::class, 'submit'])->middleware('throttle:6,10');
    Route::get('evenimente', [FormController::class, 'show']);
    Route::post('evenimente', [FormController::class, 'submit'])->middleware('throttle:6,10');
    Route::get('previzualizare/{version}', [SiteController::class, 'preview'])->name('site.preview');
    Route::get('previzualizare-tema/{code}', [SiteController::class, 'previewTheme'])->where('code', '[A-Za-z0-9_\-]+')->name('site.theme-preview');
});

Route::middleware('public')->controller(SiteController::class)->group(function () {
    Route::get('/', 'home')->name('home');
    Route::get('robots.txt', 'robots');
    Route::get('sitemap.xml', 'sitemap');
    Route::get('llms.txt', 'llms');
    Route::get('locatii', 'locations');
    Route::get('locatii/{slug}', 'location')->where('slug', '[a-z0-9\-]+');
    Route::get('arome', 'flavors');
    Route::get('galerie', 'gallery');
    Route::fallback('page');
});
