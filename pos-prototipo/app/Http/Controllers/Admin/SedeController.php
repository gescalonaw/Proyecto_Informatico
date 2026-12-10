<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Producto;
use App\Models\Sede;
use App\Models\Tenant;
use App\Models\TurnoCaja;
use App\Support\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Sedes del negocio (RF-2.2): crear, editar, desactivar y reactivar, dentro del límite del plan (RB-9).
 * Una sede no se elimina: se desactiva, y deja de aparecer en el login del POS.
 */
class SedeController extends Controller
{
    public function index(Request $request)
    {
        $tenant = Tenant::findOrFail($request->user()->tenant_id);
        $sedes = Sede::orderByDesc('activa')->orderBy('nombre')->get();
        $ventas = DB::table('ventas')->where('tenant_id', $tenant->id)->groupBy('sede_id')
            ->selectRaw('sede_id, COUNT(*) AS n')->pluck('n', 'sede_id');

        return view('admin.sedes.index', [
            'sedes' => $sedes, 'ventas' => $ventas, 'tenant' => $tenant,
            'activas' => $sedes->where('activa', true)->count(),
        ]);
    }

    public function create()
    {
        return view('admin.sedes.form', ['sede' => new Sede(['tipo' => 'tienda', 'activa' => true])]);
    }

    public function store(Request $request)
    {
        $tenant = Tenant::findOrFail($request->user()->tenant_id);
        $datos = $this->validar($request, $tenant->id);

        if ($this->limiteAlcanzado($tenant)) {
            return back()->withInput()->withErrors(['nombre' =>
                "Tu plan permite {$tenant->max_sedes} sedes activas y ya las tienes. Desactiva una o cambia de plan."]);
        }

        $sede = DB::transaction(function () use ($datos, $tenant) {
            $sede = Sede::create($datos + ['tenant_id' => $tenant->id, 'activa' => true]);

            // Todos los productos del negocio quedan disponibles en la sede nueva con stock 0.
            $ahora = now();
            Producto::pluck('id')->chunk(500)->each(function ($ids) use ($sede, $tenant, $ahora) {
                DB::table('stock_sede')->insert($ids->map(fn ($pid) => [
                    'tenant_id' => $tenant->id, 'producto_id' => $pid, 'sede_id' => $sede->id,
                    'cantidad' => 0, 'created_at' => $ahora, 'updated_at' => $ahora,
                ])->all());
            });

            return $sede;
        });

        Auditoria::registrar('sede.creada', 'sede', $sede->id, ['nombre' => $sede->nombre, 'tipo' => $sede->tipo]);

        return redirect()->route('admin.sedes')->with('ok', "Sede «{$sede->nombre}» creada.");
    }

    public function edit(int $id)
    {
        return view('admin.sedes.form', ['sede' => Sede::findOrFail($id)]);
    }

    public function update(Request $request, int $id)
    {
        $sede = Sede::findOrFail($id);
        $datos = $this->validar($request, (int) $sede->tenant_id, $sede);
        $sede->fill($datos);
        $cambios = $sede->getDirty();
        $sede->save();

        if ($cambios) {
            Auditoria::registrar('sede.editada', 'sede', $sede->id, ['despues' => $cambios]);
        }

        return redirect()->route('admin.sedes')->with('ok', "Sede «{$sede->nombre}» actualizada.");
    }

    public function estado(Request $request, int $id)
    {
        $sede = Sede::findOrFail($id);
        $tenant = Tenant::findOrFail($sede->tenant_id);

        if ($sede->activa) {
            if (TurnoCaja::abiertaEn($sede)) {
                return back()->withErrors(['sede' => "«{$sede->nombre}» tiene una caja abierta: ciérrala antes de desactivar la sede."]);
            }
            $sede->update(['activa' => false]);
            Auditoria::registrar('sede.desactivada', 'sede', $sede->id, ['nombre' => $sede->nombre]);

            return back()->with('ok', "«{$sede->nombre}» quedó desactivada. Sus ventas y cierres se conservan.");
        }

        if ($this->limiteAlcanzado($tenant)) {
            return back()->withErrors(['sede' => "Tu plan permite {$tenant->max_sedes} sedes activas: desactiva otra antes de reactivar esta."]);
        }
        $sede->update(['activa' => true]);
        Auditoria::registrar('sede.reactivada', 'sede', $sede->id, ['nombre' => $sede->nombre]);

        return back()->with('ok', "«{$sede->nombre}» está activa de nuevo.");
    }

    private function limiteAlcanzado(Tenant $tenant): bool
    {
        return Sede::where('activa', true)->count() >= (int) $tenant->max_sedes;
    }

    private function validar(Request $request, int $tenantId, ?Sede $sede = null): array
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100',
                Rule::unique('sedes', 'nombre')->where('tenant_id', $tenantId)->ignore($sede?->id)],
            'tipo' => 'required|in:bodega,tienda',
            'codigo' => 'nullable|string|max:20|regex:/^[A-Za-z0-9\-]+$/',
        ], [
            'nombre.unique' => 'Ya tienes una sede con ese nombre.',
            'codigo.regex' => 'El código solo admite letras, números y guion.',
        ]);
        $datos['codigo'] = isset($datos['codigo']) && $datos['codigo'] !== '' ? strtoupper($datos['codigo']) : null;

        return $datos;
    }
}
