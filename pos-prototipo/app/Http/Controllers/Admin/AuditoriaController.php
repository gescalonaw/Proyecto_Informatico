<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Consulta del registro de auditoría (RF-13): solo lectura, solo la dueña/o, solo su negocio. */
class AuditoriaController extends Controller
{
    public function index(Request $request)
    {
        $tenant = (int) $request->user()->tenant_id;
        $accion = (string) $request->query('accion', '');

        $eventos = DB::table('auditoria AS a')
            ->leftJoin('users AS u', 'u.id', '=', 'a.user_id')
            ->where('a.tenant_id', $tenant)
            ->when($accion !== '', fn ($q) => $q->where('a.accion', 'like', $accion . '%'))
            ->orderByDesc('a.id')
            ->select('a.*', 'u.name AS usuario', 'u.email AS email')
            ->paginate(50)->withQueryString();

        $grupos = ['login' => 'Ingresos', 'mfa' => 'MFA', 'caja' => 'Caja', 'venta' => 'Ventas', 'stock' => 'Stock',
            'producto' => 'Productos', 'sede' => 'Sedes', 'usuario' => 'Usuarios', 'negocio' => 'Negocio', 'reporte' => 'Reportes'];

        return view('admin.auditoria', ['eventos' => $eventos, 'accion' => $accion, 'grupos' => $grupos,
            'etiqueta' => fn ($a) => Auditoria::etiqueta($a)]);
    }
}
