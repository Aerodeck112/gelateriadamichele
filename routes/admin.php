<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CrudController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\InquiryController;
use App\Http\Controllers\Admin\LocationOpsController;
use App\Http\Controllers\Admin\ProductionController;
use App\Http\Controllers\Admin\RecipeController;
use App\Http\Controllers\Admin\SalesController;
use App\Http\Controllers\Admin\StockController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('autentificare', [AuthController::class, 'showLogin'])->name('login');
    Route::post('autentificare', [AuthController::class, 'login'])->middleware('throttle:20,1');
    Route::get('parola-uitata', [AuthController::class, 'showForgot'])->name('password.request');
    Route::post('parola-uitata', [AuthController::class, 'sendReset'])->middleware('throttle:5,10')->name('password.email');
    Route::get('resetare-parola/{token}', [AuthController::class, 'showReset'])->name('password.reset');
    Route::post('resetare-parola', [AuthController::class, 'reset'])->middleware('throttle:10,10')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('iesire', [AuthController::class, 'logout'])->name('logout');
    Route::get('2fa/activare', [AuthController::class, 'showTwoFactorSetup'])->name('2fa.setup');
    Route::post('2fa/activare', [AuthController::class, 'confirmTwoFactor'])->name('2fa.confirm');
    Route::get('2fa', [AuthController::class, 'showChallenge'])->name('2fa.challenge');
    Route::post('2fa', [AuthController::class, 'challenge'])->name('2fa.verify');
});

Route::middleware(['auth', '2fa'])->group(function () {
    $p = fn (string $perm) => 'permission:'.$perm;
    Route::get('/', DashboardController::class)->name('dashboard');

    // Nomenclatoare generice — permisiunea se verifică în controller, pe resursă.
    Route::prefix('n/{resource}')->name('crud.')->controller(CrudController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('adauga', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{id}/editare', 'edit')->name('edit')->whereNumber('id');
        Route::put('{id}', 'update')->name('update')->whereNumber('id');
        Route::delete('{id}', 'destroy')->name('destroy')->whereNumber('id');
    });

    Route::controller(LocationOpsController::class)->group(function () {
        Route::get('locatii/{location}/program', 'hours')->name('locations.hours');
        Route::post('locatii/{location}/program', 'saveHours')->name('locations.hours.save');
        Route::get('disponibilitate', 'availability')->middleware('permission:disponibilitate.vede')->name('availability.index');
        Route::post('disponibilitate/{location}', 'saveAvailability')->name('availability.save');
    });

    Route::controller(DocumentController::class)->prefix('documente')->name('documents.')->group(function () use ($p) {
        Route::get('/', 'index')->middleware($p('stoc.vede'))->name('index');
        Route::get('nou', 'create')->middleware($p('stoc.editeaza'))->name('create');
        Route::post('/', 'store')->middleware($p('stoc.editeaza'))->name('store');
        Route::get('{document}', 'show')->middleware($p('stoc.vede'))->name('show');
        Route::post('{document}/confirma', 'confirm')->middleware($p('stoc.confirma'))->name('confirm');
        Route::post('{document}/receptioneaza', 'receive')->middleware($p('stoc.confirma'))->name('receive');
        Route::post('{document}/storneaza', 'reverse')->middleware($p('stoc.storneaza'))->name('reverse');
        Route::delete('{document}', 'destroy')->middleware($p('stoc.editeaza'))->name('destroy');
    });
    Route::get('stoc', [StockController::class, 'index'])->middleware($p('stoc.vede'))->name('stock.index');
    Route::get('stoc/articol/{item}', [StockController::class, 'ledger'])->middleware($p('stoc.vede'))->name('stock.ledger');
    Route::get('rapoarte', [StockController::class, 'reports'])->middleware($p('rapoarte.vede'))->name('reports.index');

    Route::controller(RecipeController::class)->prefix('retete')->name('recipes.')->group(function () use ($p) {
        Route::get('/', 'index')->middleware($p('retete.vede'))->name('index');
        Route::get('{recipe}', 'show')->middleware($p('retete.vede'))->name('show');
        Route::middleware($p('retete.editeaza'))->group(function () {
            Route::post('/', 'store')->name('store');
            Route::post('{recipe}/versiune', 'newVersion')->name('version');
            Route::put('versiune/{version}', 'update')->name('update');
            Route::post('versiune/{version}/activeaza', 'activate')->name('activate');
            Route::post('versiune/{version}/ingredient', 'addIngredient')->name('ingredient.add');
            Route::delete('versiune/{version}/ingredient/{ingredient}', 'removeIngredient')->name('ingredient.remove');
        });
    });
    Route::controller(ProductionController::class)->prefix('productie')->name('production.')->group(function () use ($p) {
        Route::get('/', 'index')->middleware($p('productie.vede'))->name('index');
        Route::post('/', 'store')->middleware($p('productie.editeaza'))->name('store');
        Route::get('{order}', 'show')->middleware($p('productie.vede'))->name('show');
        Route::put('{order}', 'update')->middleware($p('productie.editeaza'))->name('update');
        Route::post('{order}/valideaza', 'confirm')->middleware($p('productie.confirma'))->name('confirm');
        Route::post('{order}/storneaza', 'reverse')->middleware($p('stoc.storneaza'))->name('reverse');
    });
    Route::controller(SalesController::class)->group(function () use ($p) {
        Route::get('rapoarte-z', 'zIndex')->middleware($p('vanzari.vede'))->name('z.index');
        Route::post('rapoarte-z', 'zStore')->middleware($p('vanzari.editeaza'))->name('z.store');
        Route::get('import-vanzari', 'importIndex')->middleware($p('vanzari.vede'))->name('sales.index');
        Route::post('import-vanzari', 'importStep')->middleware($p('vanzari.editeaza'))->name('sales.step');
    });

    Route::controller(InquiryController::class)->group(function () use ($p) {
        Route::get('cereri', 'index')->middleware($p('cereri.vede'))->name('inquiries.index');
        Route::get('cereri/export', 'export')->middleware($p('cereri.exporta'))->name('inquiries.export');
        Route::get('cereri/{inquiry}', 'show')->middleware($p('cereri.vede'))->name('inquiries.show');
        Route::put('cereri/{inquiry}', 'update')->middleware($p('cereri.editeaza'))->name('inquiries.update');
        Route::post('cereri/{inquiry}/oferta', 'offer')->middleware($p('cereri.editeaza'))->name('inquiries.offer');
        Route::post('cereri/{inquiry}/notificare', 'retryNotification')->middleware($p('cereri.editeaza'))->name('inquiries.notify');
        Route::post('cereri/{inquiry}/anonimizare', 'anonymize')->middleware($p('cereri.anonimizeaza'))->name('inquiries.anonymize');
        Route::get('oferte/{offer}/pdf', 'offerPdf')->middleware($p('cereri.vede'))->name('offers.pdf');
    });

    Route::controller(UserController::class)->group(function () use ($p) {
        Route::get('utilizatori', 'index')->middleware($p('utilizatori.vede'))->name('users.index');
        Route::get('roluri', 'roles')->middleware($p('utilizatori.vede'))->name('roles.index');
        Route::get('istoric', 'audit')->middleware($p('audit.vede'))->name('audit.index');
        Route::middleware($p('utilizatori.editeaza'))->group(function () {
            Route::get('utilizatori/nou', 'edit')->name('users.create');
            Route::post('utilizatori', 'save')->name('users.store');
            Route::get('utilizatori/{user}', 'edit')->name('users.edit');
            Route::post('utilizatori/{user}', 'save')->name('users.update');
            Route::post('utilizatori/{user}/2fa', 'resetTwoFactor')->name('users.2fa');
            Route::post('roluri', 'saveRole')->name('roles.store');
            Route::post('roluri/{role}', 'saveRole')->name('roles.update');
        });
    });
});
