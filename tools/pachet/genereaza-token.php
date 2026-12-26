<?php

/*
 * Generează un token de instalare de unică folosință și amprenta lui SHA-256.
 *
 *   php tools/pachet/genereaza-token.php
 *
 * Tokenul se comunică separat persoanei care instalează (nu prin același canal cu arhiva ZIP).
 * În pachet ajunge numai amprenta, în zona privată: app-private/instalare/token.hash.
 * Pentru a înlocui tokenul unui pachet deja încărcat pe server: scrieți linia „sha256:…” afișată mai jos
 * în fișierul privat app-private/instalare/token.hash (File Manager → Edit).
 */

declare(strict_types=1);

PHP_SAPI === 'cli' || exit(1);

$token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$amprenta = 'sha256:'.hash('sha256', $token);

if (in_array('--json', $argv, true)) {
    echo json_encode(['token' => $token, 'amprenta' => $amprenta]), "\n";
    exit;
}
echo "Token de instalare (se comunică separat, nu se pune pe server):\n  {$token}\n\n";
echo "Conținutul fișierului privat app-private/instalare/token.hash:\n  {$amprenta}\n";
