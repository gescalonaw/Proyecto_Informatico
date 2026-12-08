<?php

namespace App\Support;

/**
 * Hash de relleno para el login y el cambio de cajera.
 *
 * Se verifica siempre una clave contra un hash, exista o no el usuario, para que el tiempo de respuesta
 * no revele si el correo está registrado. Debe usar el mismo algoritmo y los mismos parámetros que
 * config/hashing.php (Argon2id, m=19456, t=2, p=1); con otro algoritmo, Hash::check lanza excepción.
 * Si se cambian los parámetros, regenerarlo con:
 *   php -r 'echo password_hash("x", PASSWORD_ARGON2ID, ["memory_cost"=>19456,"time_cost"=>2,"threads"=>1]);'
 */
final class ClaveRelleno
{
    public const HASH = '$argon2id$v=19$m=19456,t=2,p=1$TGU5b2g3Vmt4em56cWRpaw$u66DulB3rXdr2aTYfm/mUIia/c0QH6dugYXG99YF/Bs';
}
