<?php

/*
 * Punctul de intrare public pentru instalarea pe cPanel: aplicația stă în afara rădăcinii publice.
 * Calea către directorul privat se configurează în „cale-aplicatie.php”.
 */

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

$privat = rtrim((string) (require __DIR__.'/cale-aplicatie.php'), '/');

$raspunsStatic = static function (int $cod, string $titlu, string $mesaj): never {
    http_response_code($cod);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    if ($cod === 503) {
        header('Retry-After: 300');
    }
    echo '<!doctype html><html lang="ro"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<title>'.$titlu.'</title><body style="font-family:system-ui,sans-serif;max-width:36rem;margin:15vh auto;padding:0 1.5rem;color:#2b2420">'
        .'<h1 style="font-size:1.5rem">'.$titlu.'</h1><p>'.$mesaj.'</p></body></html>';
    exit;
};

// Aplicația nu este instalată încă (lipsește configurația privată).
if (! is_file($privat.'/.env') || ! is_file($privat.'/vendor/autoload.php')) {
    // Folosit de instalator pentru a verifica rescrierea adreselor (.htaccess / mod_rewrite).
    if (str_ends_with((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/gdm-verificare-rescriere')) {
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo 'rescriere-ok';
        exit;
    }
    $raspunsStatic(503, 'Site în curs de instalare', 'Site-ul nu este instalat încă. Reveniți în scurt timp.');
}

// Mod mentenanță pornit de procedura de actualizare (instalare/actualizare.php): nu se încarcă deloc codul aplicației.
if (is_file($privat.'/storage/framework/gdm-mentenanta')) {
    $raspunsStatic(503, 'Revenim imediat', 'Site-ul este în curs de actualizare. Vă rugăm să reveniți în câteva minute.');
}

// Mod mentenanță Laravel (php artisan down).
if (file_exists($maintenance = $privat.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require $privat.'/vendor/autoload.php';

/** @var Application $app */
$app = require_once $privat.'/bootstrap/app.php';

// Fișierele publice (build, media) sunt în acest director, nu în <privat>/public.
$app->usePublicPath(__DIR__);

$app->handleRequest(Request::capture());
