<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Auditoria;
use Illuminate\Http\Request;

/** Configuración del negocio: umbral de descuadre que dispara la alerta por correo (RB-4, RF-6). */
class ConfiguracionController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.configuracion', ['tenant' => Tenant::findOrFail($request->user()->tenant_id)]);
    }

    public function guardar(Request $request)
    {
        $tenant = Tenant::findOrFail($request->user()->tenant_id);
        $datos = $request->validate(['umbral_descuadre_clp' => 'required|integer|min:0|max:10000000']);
        $antes = (int) $tenant->umbral_descuadre_clp;
        $tenant->update($datos);
        Auditoria::registrar('negocio.configurado', 'negocio', $tenant->id,
            ['umbral_descuadre' => ['antes' => $antes, 'despues' => (int) $datos['umbral_descuadre_clp']]]);

        return back()->with('ok', 'Configuración guardada.');
    }
}
