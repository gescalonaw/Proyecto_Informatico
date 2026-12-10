<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

/** CI-2 · TOTP según la RFC 6238 (vectores de prueba oficiales, SHA-1, recortados a 6 dígitos). */
class TotpTest extends TestCase
{
    private const SECRETO_RFC = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890" en Base32

    public function test_vectores_de_la_rfc_6238(): void
    {
        // RFC 6238, anexo B (8 dígitos): 94287082, 07081804, 14050471, 89005924 → últimos 6.
        $this->assertSame('287082', Totp::codigo(self::SECRETO_RFC, 59));
        $this->assertSame('081804', Totp::codigo(self::SECRETO_RFC, 1111111109));
        $this->assertSame('050471', Totp::codigo(self::SECRETO_RFC, 1111111111));
        $this->assertSame('005924', Totp::codigo(self::SECRETO_RFC, 1234567890));
    }

    public function test_base32_ida_y_vuelta(): void
    {
        $this->assertSame(self::SECRETO_RFC, Totp::base32('12345678901234567890'));
        $this->assertSame('12345678901234567890', Totp::desdeBase32(self::SECRETO_RFC));
        $s = Totp::nuevoSecreto();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $s);
    }

    public function test_acepta_un_paso_de_desfase_y_no_mas(): void
    {
        $t = 1_700_000_000;
        $s = Totp::nuevoSecreto();
        $this->assertTrue(Totp::verificar($s, Totp::codigo($s, $t), $t));
        $this->assertTrue(Totp::verificar($s, Totp::codigo($s, $t - 30), $t));
        $this->assertTrue(Totp::verificar($s, Totp::codigo($s, $t + 30), $t));
        $this->assertFalse(Totp::verificar($s, Totp::codigo($s, $t - 90), $t));
        $this->assertFalse(Totp::verificar($s, 'abc', $t));
        $this->assertTrue(Totp::verificar($s, substr_replace(Totp::codigo($s, $t), ' ', 3, 0), $t)); // "123 456"
    }

    public function test_uri_para_apps_de_autenticacion(): void
    {
        $uri = Totp::uri('ABCDEFGH', 'dueno@negocio1.cl');
        $this->assertStringStartsWith('otpauth://totp/POS%20Multisede%3Adueno%40negocio1.cl?secret=ABCDEFGH', $uri);
        $this->assertStringContainsString('period=30', $uri);
    }
}
