<?php

namespace App\Support;

/**
 * Códigos de un solo uso basados en tiempo (TOTP, RFC 6238) para el MFA de la dueña (RF-1, CI-2).
 * Compatible con Google Authenticator, Microsoft Authenticator y similares:
 * HMAC-SHA1, pasos de 30 s, 6 dígitos, secreto en Base32.
 * Se implementa aquí (unas 60 líneas) para no sumar una dependencia externa.
 */
class Totp
{
    private const ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    public const PASO = 30;
    public const DIGITOS = 6;

    /** Secreto aleatorio de 160 bits (32 caracteres Base32), el tamaño que recomienda la RFC 4226. */
    public static function nuevoSecreto(): string
    {
        return self::base32(random_bytes(20));
    }

    /** Código para un instante (por defecto, ahora). */
    public static function codigo(string $secreto, ?int $instante = null): string
    {
        $contador = intdiv($instante ?? time(), self::PASO);
        $hmac = hash_hmac('sha1', pack('J', $contador), self::desdeBase32($secreto), true);
        $offset = ord($hmac[19]) & 0x0F;
        $valor = ((ord($hmac[$offset]) & 0x7F) << 24)
            | (ord($hmac[$offset + 1]) << 16)
            | (ord($hmac[$offset + 2]) << 8)
            | ord($hmac[$offset + 3]);

        return str_pad((string) ($valor % (10 ** self::DIGITOS)), self::DIGITOS, '0', STR_PAD_LEFT);
    }

    /** Acepta el paso actual y uno antes o después (±30 s), por desfase del reloj del teléfono. */
    public static function verificar(string $secreto, string $codigo, ?int $instante = null): bool
    {
        $codigo = preg_replace('/\D/', '', $codigo);
        if (strlen($codigo) !== self::DIGITOS) {
            return false;
        }
        $t = $instante ?? time();
        foreach ([-1, 0, 1] as $desfase) {
            if (hash_equals(self::codigo($secreto, $t + $desfase * self::PASO), $codigo)) {
                return true;
            }
        }

        return false;
    }

    /** URI que leen las apps de autenticación (también sirve para generar un QR). */
    public static function uri(string $secreto, string $cuenta, string $emisor = 'POS Multisede'): string
    {
        return 'otpauth://totp/' . rawurlencode($emisor . ':' . $cuenta)
            . '?secret=' . $secreto . '&issuer=' . rawurlencode($emisor)
            . '&algorithm=SHA1&digits=' . self::DIGITOS . '&period=' . self::PASO;
    }

    /** Secreto en grupos de 4 para copiarlo a mano en la app. */
    public static function legible(string $secreto): string
    {
        return trim(chunk_split($secreto, 4, ' '));
    }

    public static function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $salida = '';
        foreach (str_split($bits, 5) as $grupo) {
            $salida .= self::ALFABETO[bindec(str_pad($grupo, 5, '0'))];
        }

        return $salida;
    }

    public static function desdeBase32(string $texto): string
    {
        $texto = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $texto));
        $bits = '';
        foreach (str_split($texto) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALFABETO, $c)), 5, '0', STR_PAD_LEFT);
        }
        $salida = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $salida .= chr(bindec($byte));
            }
        }

        return $salida;
    }
}
