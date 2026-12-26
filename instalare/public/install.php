<?php

/*
 * Instalatorul Gelateria da Michele — doar punctul de intrare public.
 * Toată logica, tokenul (doar amprenta lui), starea și blocarea după instalare se află în zona privată.
 * După instalare, acest fișier răspunde „404” oricui; se recomandă totuși ștergerea lui din File Manager.
 */

declare(strict_types=1);

$refuz = static function (): never {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    echo "404 — Pagina nu există.\n";
    exit;
};

$fisierCale = __DIR__.'/cale-aplicatie.php';
$privat = is_file($fisierCale) ? rtrim((string) (require $fisierCale), '/') : '';
$clasa = $privat.'/instalare/Instalator.php';
if ($privat === '' || ! is_file($clasa)) {
    $refuz();
}

require $clasa;

(new Gdm\Instalare\Instalator($privat, __DIR__, $refuz))->ruleaza();
