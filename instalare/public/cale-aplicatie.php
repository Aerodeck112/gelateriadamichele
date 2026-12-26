<?php

/*
 * Calea către directorul PRIVAT al aplicației (cel care conține „artisan”, „vendor”, „.env”).
 *
 * Instalare standard cPanel (domeniul principal):
 *     /home/UTILIZATOR/app-private      ← aplicația privată
 *     /home/UTILIZATOR/public_html      ← acest director
 * Valoarea implicită de mai jos este corectă și nu trebuie schimbată.
 *
 * Domeniu adițional / subdomeniu, de exemplu cu rădăcina /home/UTILIZATOR/public_html/exemplu.ro
 * sau /home/UTILIZATOR/exemplu.ro: scrieți calea completă, de exemplu
 *     return '/home/UTILIZATOR/app-private';
 *
 * Directorul privat NU are voie să fie în interiorul rădăcinii publice a vreunui domeniu.
 */

return __DIR__.'/../app-private';
