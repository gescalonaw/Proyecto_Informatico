<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Algoritmo de hash de contraseñas (RNF-S-1)
    |--------------------------------------------------------------------------
    | Argon2id con los mínimos de OWASP (Password Storage Cheat Sheet):
    | memoria m >= 19 MiB (19456 KiB), iteraciones t >= 2, paralelismo p = 1.
    | Los parámetros se calibraron midiendo el tiempo de login: ver poc/hash/README_hash.md.
    | Cambiar el driver por HASH_DRIVER en .env solo para pruebas locales.
    */

    'driver' => env('HASH_DRIVER', 'argon2id'),

    'bcrypt' => [
        'rounds' => env('BCRYPT_ROUNDS', 12),
        'verify' => env('HASH_VERIFY', true),
        'limit' => env('BCRYPT_LIMIT'),
    ],

    'argon' => [
        'memory' => env('ARGON_MEMORY', 19456),
        'threads' => env('ARGON_THREADS', 1),
        'time' => env('ARGON_TIME', 2),
        'verify' => env('HASH_VERIFY', true),
    ],

    'rehash_on_login' => true,

];
