<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CrudController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeviceController;
use App\Http\Controllers\Admin\DocumentController;
use App\Http\Controllers\Admin\GalleryController;
use App\Http\Controllers\Admin\ImportController;
use App\Http\Controllers\Admin\InquiryController;
use App\Http\Controllers\Admin\LocationOpsController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\PageController;
use App\Http\Controllers\Admin\ProductionController;
use App\Http\Controllers\Admin\RecipeController;
use App\Http\Controllers\Admin\SalesController;
use App\Http\Controllers\Admin\SettingsController;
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

    // Tablete Android: restricția pe locație se verifică în controller, pe casa de marcat.
    Route::controller(DeviceController::class)->prefix('dispozitive')->name('devices.')->group(function () use ($p) {
        Route::get('/', 'index')->middleware($p('dispozitive.vede'))->name('index');
        Route::post('cod', 'code')->middleware([$p('dispozitive.administreaza'), 'throttle:20,1'])->name('code');
        Route::post('{device}/revoca', 'revoke')->middleware($p('dispozitive.administreaza'))->name('revoke')->whereNumber('device');
        Route::post('vanzari/{sale}/reia', 'reprocess')->middleware($p('dispozitive.administreaza'))->name('reprocess')->whereNumber('sale');
        Route::post('apk', 'uploadApk')->middleware($p('setari.editeaza'))->name('apk');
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

    // ——— CMS: pagini, media, galerii, setări, import ———
    Route::controller(PageController::class)->prefix('pagini')->name('pages.')->group(function () use ($p) {
        Route::get('/', 'index')->middleware($p('continut.vede'))->name('index');
        Route::get('noua', 'create')->middleware($p('continut.editeaza'))->name('create');
        Route::post('/', 'store')->middleware($p('continut.editeaza'))->name('store');
        Route::get('{page}', 'edit')->middleware($p('continut.vede'))->name('edit')->whereNumber('page');
        Route::post('{page}', 'save')->middleware($p('continut.editeaza'))->name('save')->whereNumber('page');
        Route::get('{page}/versiuni/{version}/previzualizare', 'preview')->middleware($p('continut.vede'))->name('preview');
        Route::post('{page}/versiuni/{version}/restaureaza', 'restore')->middleware($p('continut.editeaza'))->name('restore');
        Route::post('{page}/versiuni/{version}/publica', 'publish')->middleware($p('continut.publica'))->name('publish');
        Route::post('{page}/versiuni/{version}/programeaza', 'schedule')->middleware($p('continut.publica'))->name('schedule');
        Route::post('{page}/versiuni/{version}/anuleaza-programarea', 'unschedule')->middleware($p('continut.publica'))->name('unschedule');
        Route::post('{page}/retrage', 'unpublish')->middleware($p('continut.publica'))->name('unpublish');
    });
    Route::controller(MediaController::class)->prefix('media')->name('media.')->group(function () use ($p) {
        Route::get('/', 'index')->middleware($p('media.vede'))->name('index');
        Route::get('selector', 'picker')->middleware($p('media.vede'))->name('picker');
        Route::post('/', 'store')->middleware($p('media.editeaza'))->name('store');
        Route::get('{media}', 'edit')->middleware($p('media.vede'))->name('edit')->whereNumber('media');
        Route::put('{media}', 'update')->middleware($p('media.editeaza'))->name('update')->whereNumber('media');
        Route::delete('{media}', 'destroy')->middleware($p('media.editeaza'))->name('destroy')->whereNumber('media');
    });
    Route::controller(GalleryController::class)->group(function () use ($p) {
        Route::get('galerii', 'index')->middleware($p('continut.vede'))->name('galleries.index');
        Route::get('galerii/{gallery}', 'show')->middleware($p('continut.vede'))->name('galleries.show');
        Route::middleware($p('continut.editeaza'))->group(function () {
            Route::post('galerii', 'store')->name('galleries.store');
            Route::put('galerii/{gallery}', 'update')->name('galleries.update');
            Route::delete('galerii/{gallery}', 'destroy')->name('galleries.destroy');
            Route::post('galerii/{gallery}/fotografii', 'addItems')->name('galleries.items.add');
            Route::put('galerii/{gallery}/fotografii/{item}', 'updateItem')->name('galleries.items.update');
            Route::delete('galerii/{gallery}/fotografii/{item}', 'removeItem')->name('galleries.items.remove');
        });
        // Fotografiile locațiilor: permisiunea se verifică în controller, pe locație.
        Route::get('locatii/{location}/fotografii', 'locationPhotos')->name('locations.photos');
        Route::post('locatii/{location}/fotografii', 'addLocationPhotos')->name('locations.photos.add');
        Route::post('locatii/{location}/fotografii/{row}', 'updateLocationPhoto')->name('locations.photos.update')->whereNumber('row');
    });
    Route::controller(SettingsController::class)->group(function () use ($p) {
        Route::get('setari', 'index')->middleware($p('setari.vede'))->name('settings.index');
        Route::post('setari/{group}', 'save')->middleware($p('setari.editeaza'))->name('settings.save');
        Route::get('teme/{theme}/previzualizare', 'previewTheme')->middleware($p('continut.vede'))->name('themes.preview');
    });
    Route::controller(ImportController::class)->prefix('import-continut')->name('import.')->middleware($p('continut.publica'))->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('incarca', 'upload')->name('upload');
        Route::post('{package}/simulare', 'simulate')->name('simulate');
        Route::post('{package}/ruleaza', 'run')->name('run');
        Route::post('{package}/reseteaza', 'reset')->name('reset');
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
