<?php
/**
 * Calibración del hash de contraseñas (RNF-S-1): mide cuánto tarda password_hash / password_verify
 * con Argon2id para varias combinaciones de parámetros equivalentes de OWASP, y con bcrypt (costo 12) como referencia.
 *
 * Uso:  php poc/hash/calibrar_argon2id.php [repeticiones]     (por defecto 30)
 * Criterio (E1/E2): el login completo debe responder en menos de 1 s; el hash es solo una parte, por eso
 * se exige que el verify quede bajo ~250 ms en el servidor objetivo. Mide en el VPS, no solo en tu notebook.
 */
if (! defined('PASSWORD_ARGON2ID')) {
    fwrite(STDERR, "Este PHP no trae Argon2id (se necesita libargon2 o sodium).\n");
    exit(1);
}

$n = (int) ($argv[1] ?? 30);
$clave = 'secreto123';
$configs = [
    'Argon2id m=19456 KiB t=2 p=1 (mínimo OWASP, elegido)' => [PASSWORD_ARGON2ID, ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1]],
    'Argon2id m=12288 KiB t=3 p=1 (OWASP)'                  => [PASSWORD_ARGON2ID, ['memory_cost' => 12288, 'time_cost' => 3, 'threads' => 1]],
    'Argon2id m=9216 KiB  t=4 p=1 (OWASP)'                  => [PASSWORD_ARGON2ID, ['memory_cost' => 9216, 'time_cost' => 4, 'threads' => 1]],
    'Argon2id m=7168 KiB  t=5 p=1 (OWASP)'                  => [PASSWORD_ARGON2ID, ['memory_cost' => 7168, 'time_cost' => 5, 'threads' => 1]],
    'Argon2id m=65536 KiB t=4 p=1 (defecto Laravel)'        => [PASSWORD_ARGON2ID, ['memory_cost' => 65536, 'time_cost' => 4, 'threads' => 1]],
    'bcrypt cost=12 (referencia, antes)'                    => [PASSWORD_BCRYPT, ['cost' => 12]],
];

function percentil(array $v, float $p): float
{
    sort($v);
    return $v[(int) min(count($v) - 1, ceil($p * count($v)) - 1)];
}

printf("PHP %s · %d repeticiones por configuración\n\n", PHP_VERSION, $n);
printf("%-56s %10s %10s %10s %10s\n", 'Configuración', 'hash med', 'hash p95', 'verif med', 'verif p95');
foreach ($configs as $nombre => [$algo, $opts]) {
    $th = $tv = [];
    for ($i = 0; $i < $n; $i++) {
        $t = hrtime(true);
        $h = password_hash($clave, $algo, $opts);
        $th[] = (hrtime(true) - $t) / 1e6;
        $t = hrtime(true);
        $ok = password_verify($clave, $h);
        $tv[] = (hrtime(true) - $t) / 1e6;
        if (! $ok) {
            fwrite(STDERR, "verify falló\n");
            exit(1);
        }
    }
    printf("%-56s %8.1f ms %8.1f ms %8.1f ms %8.1f ms\n", $nombre, array_sum($th) / $n, percentil($th, .95), array_sum($tv) / $n, percentil($tv, .95));
}
echo "\nMemoria por verificación simultánea = m (p. ej. 19 MiB). Con 2 workers: ≈ 38 MiB como máximo en login.\n";
