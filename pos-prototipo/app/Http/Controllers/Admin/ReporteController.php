<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sede;
use App\Support\Auditoria;
use App\Support\Fmt;
use App\Support\Periodo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * RF-10: exportar las ventas del periodo a CSV (UTF-8 con BOM y separador «;», que Excel
 * en español de Chile abre directo). Una fila por venta, con el desglose por medio de pago.
 */
class ReporteController extends Controller
{
    public function ventasCsv(Request $request)
    {
        $tenant = (int) $request->user()->tenant_id;
        $periodo = Periodo::desde($request->query('periodo'));
        $sedeId = (int) $request->query('sede', 0);
        if ($sedeId && ! Sede::whereKey($sedeId)->exists()) { // el filtro del negocio ya excluye otras empresas
            $sedeId = 0;
        }

        $ventas = DB::table('ventas')
            ->join('sedes', 'sedes.id', '=', 'ventas.sede_id')
            ->join('users', 'users.id', '=', 'ventas.usuario_id')
            ->where('ventas.tenant_id', $tenant)
            ->whereBetween('ventas.created_at', [$periodo->desdeUtc(), $periodo->hastaUtc()])
            ->when($sedeId, fn ($q) => $q->where('ventas.sede_id', $sedeId))
            ->orderBy('ventas.created_at')
            ->get(['ventas.id', 'ventas.created_at', 'ventas.referencia', 'sedes.nombre AS sede', 'users.name AS cajera',
                'ventas.subtotal_clp', 'ventas.descuento_clp', 'ventas.total_clp']);

        $pagos = DB::table('venta_pagos')->whereIn('venta_id', $ventas->pluck('id'))
            ->get(['venta_id', 'metodo', 'monto_clp'])->groupBy('venta_id');

        Auditoria::registrar('reporte.exportado', 'reporte', null,
            ['periodo' => $periodo->clave, 'sede_id' => $sedeId ?: null, 'filas' => $ventas->count()]);

        $nombre = 'ventas_' . $periodo->desdeLocal->format('Ymd') . '_' . $periodo->hastaLocal->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($ventas, $pagos) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Fecha (hora de Chile)', 'Referencia', 'Sede', 'Cajera', 'Subtotal', 'Descuento', 'Total',
                'Efectivo', 'Débito', 'Crédito', 'Transferencia'], ';');
            foreach ($ventas as $v) {
                $p = ($pagos[$v->id] ?? collect())->pluck('monto_clp', 'metodo');
                fputcsv($out, [Fmt::fecha($v->created_at, 'd/m/Y H:i:s'), $v->referencia, $v->sede, $v->cajera,
                    $v->subtotal_clp, $v->descuento_clp, $v->total_clp,
                    (int) ($p['efectivo'] ?? 0), (int) ($p['debito'] ?? 0), (int) ($p['credito'] ?? 0), (int) ($p['transferencia'] ?? 0)], ';');
            }
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
