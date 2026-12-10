<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Registro de auditoría (RF-13, RNF-S-4): quién, qué, sobre qué y cuándo.
 * Es de solo agregado: el sistema no ofrece editar ni borrar filas.
 */
class Auditoria
{
    /** Acciones que el panel muestra con un nombre legible. */
    public const ACCIONES = [
        'login.ok' => 'Inicio de sesión',
        'login.fallido' => 'Inicio de sesión fallido',
        'login.bloqueado' => 'Cuenta bloqueada por intentos',
        'mfa.activado' => 'MFA activado',
        'mfa.desactivado' => 'MFA desactivado',
        'mfa.fallido' => 'Código MFA incorrecto',
        'negocio.registrado' => 'Negocio registrado',
        'negocio.activado' => 'Cuenta activada',
        'negocio.configurado' => 'Configuración del negocio',
        'caja.abierta' => 'Apertura de caja',
        'caja.cerrada' => 'Cierre de caja',
        'caja.alerta_descuadre' => 'Alerta de descuadre enviada',
        'caja.cambio_cajera' => 'Cambio de cajera',
        'venta.registrada' => 'Venta',
        'stock.ajuste' => 'Ajuste de stock',
        'stock.minimo' => 'Stock mínimo cambiado',
        'producto.creado' => 'Producto creado',
        'producto.editado' => 'Producto editado',
        'producto.desactivado' => 'Producto desactivado',
        'producto.reactivado' => 'Producto reactivado',
        'sede.creada' => 'Sede creada',
        'sede.editada' => 'Sede editada',
        'sede.desactivada' => 'Sede desactivada',
        'sede.reactivada' => 'Sede reactivada',
        'usuario.creado' => 'Usuario creado',
        'usuario.editado' => 'Usuario editado',
        'usuario.desactivado' => 'Usuario desactivado',
        'usuario.reactivado' => 'Usuario reactivado',
        'reporte.exportado' => 'Reporte exportado',
    ];

    public static function registrar(
        string $accion,
        ?string $entidad = null,
        ?int $entidadId = null,
        array $detalle = [],
        ?int $userId = null,
        ?int $tenantId = null,
    ): void {
        $user = Auth::user();

        DB::table('auditoria')->insert([
            'tenant_id' => $tenantId ?? TenantContext::id() ?? $user?->tenant_id,
            'user_id' => $userId ?? $user?->id,
            'accion' => $accion,
            'entidad' => $entidad,
            'entidad_id' => $entidadId,
            'detalle' => $detalle ? json_encode($detalle, JSON_UNESCAPED_UNICODE) : null,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }

    public static function etiqueta(string $accion): string
    {
        return self::ACCIONES[$accion] ?? $accion;
    }
}
