<?php

namespace Tests\Feature;

use App\Support\ClaveRelleno;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * RNF-S-1: las contraseñas se guardan con Argon2id y los mínimos de OWASP (m >= 19 MiB, t >= 2, p = 1).
 */
class HashClavesTest extends TestCase
{
    public function test_las_claves_se_guardan_con_argon2id_y_parametros_owasp(): void
    {
        $hash = Hash::make('secreto123');

        $this->assertStringStartsWith('$argon2id$', $hash);
        $info = password_get_info($hash);
        $this->assertSame('argon2id', $info['algoName']);
        $this->assertGreaterThanOrEqual(19456, $info['options']['memory_cost']);
        $this->assertGreaterThanOrEqual(2, $info['options']['time_cost']);
        $this->assertSame(1, $info['options']['threads']);
    }

    public function test_verifica_la_clave_correcta_y_rechaza_la_incorrecta(): void
    {
        $hash = Hash::make('secreto123');

        $this->assertTrue(Hash::check('secreto123', $hash));
        $this->assertFalse(Hash::check('otra-clave', $hash));
    }

    public function test_dos_hashes_de_la_misma_clave_son_distintos_por_la_sal(): void
    {
        $this->assertNotSame(Hash::make('secreto123'), Hash::make('secreto123'));
    }

    public function test_el_hash_de_relleno_usa_los_mismos_parametros_que_la_configuracion(): void
    {
        $info = password_get_info(ClaveRelleno::HASH);

        $this->assertSame('argon2id', $info['algoName']);
        $this->assertSame((int) config('hashing.argon.memory'), $info['options']['memory_cost']);
        $this->assertSame((int) config('hashing.argon.time'), $info['options']['time_cost']);
        $this->assertSame((int) config('hashing.argon.threads'), $info['options']['threads']);
        // Debe poder verificarse sin lanzar excepción (con otro algoritmo, Hash::check falla).
        $this->assertFalse(Hash::check('cualquier-cosa', ClaveRelleno::HASH));
    }
}
