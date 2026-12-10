<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Producto;
use App\Models\Sede;
use App\Support\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Catálogo de productos (RF-3.1 alta, RF-3.2 edición, RF-3.3 desactivación lógica).
 * RB-6: SKU y código de barras únicos dentro del negocio. Precio en CLP entero > 0.
 * El costo lo ve y lo edita solo la dueña/o (RB-10). La cajera no entra al panel.
 */
class ProductoController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $estado = $request->query('estado', 'activos'); // activos | inactivos | todos

        $productos = Producto::query()
            ->when($estado === 'activos', fn ($w) => $w->where('activo', true))
            ->when($estado === 'inactivos', fn ($w) => $w->where('activo', false))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x
                ->where('nombre', 'like', "%$q%")->orWhere('sku', 'like', "%$q%")->orWhere('codigo_barras', $q)))
            ->orderBy('nombre')
            ->paginate(50)->withQueryString();

        return view('admin.productos.index', [
            'productos' => $productos, 'q' => $q, 'estado' => $estado,
            'verCosto' => $request->user()->rol === 'dueno',
        ]);
    }

    public function create(Request $request)
    {
        return view('admin.productos.form', ['producto' => new Producto(['activo' => true]), 'verCosto' => $request->user()->rol === 'dueno']);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request);
        $tenant = (int) $request->user()->tenant_id;

        $producto = DB::transaction(function () use ($datos, $tenant) {
            $producto = Producto::create($datos + ['tenant_id' => $tenant, 'activo' => true]);

            // RF-3.1: queda disponible en todas las sedes con stock 0.
            $ahora = now();
            $filas = Sede::pluck('id')->map(fn ($sedeId) => [
                'tenant_id' => $tenant, 'producto_id' => $producto->id, 'sede_id' => $sedeId,
                'cantidad' => 0, 'created_at' => $ahora, 'updated_at' => $ahora,
            ])->all();
            if ($filas) {
                DB::table('stock_sede')->insert($filas);
            }

            return $producto;
        });

        Auditoria::registrar('producto.creado', 'producto', $producto->id,
            ['sku' => $producto->sku, 'nombre' => $producto->nombre, 'precio' => $producto->precio_clp]);

        return redirect()->route('admin.productos')->with('ok', "Producto «{$producto->nombre}» creado con stock 0 en todas las sedes.");
    }

    public function edit(Request $request, int $id)
    {
        return view('admin.productos.form', ['producto' => Producto::findOrFail($id), 'verCosto' => $request->user()->rol === 'dueno']);
    }

    public function update(Request $request, int $id)
    {
        $producto = Producto::findOrFail($id); // otro negocio: 404 por el filtro del negocio
        $datos = $this->validar($request, $producto);

        $antes = $producto->only(array_keys($datos));
        $producto->fill($datos);
        $cambios = $producto->getDirty();
        $producto->save();

        if ($cambios) {
            Auditoria::registrar('producto.editado', 'producto', $producto->id, [
                'antes' => array_intersect_key($antes, $cambios), 'despues' => $cambios,
            ]);
        }

        return redirect()->route('admin.productos')->with('ok', "Producto «{$producto->nombre}» actualizado.");
    }

    /** RF-3.3: se desactiva (deja de venderse) o se reactiva; nunca se borra, para no romper el historial. */
    public function estado(Request $request, int $id)
    {
        $producto = Producto::findOrFail($id);
        $producto->update(['activo' => ! $producto->activo]);
        Auditoria::registrar($producto->activo ? 'producto.reactivado' : 'producto.desactivado', 'producto', $producto->id,
            ['sku' => $producto->sku]);

        return back()->with('ok', $producto->activo
            ? "«{$producto->nombre}» vuelve a estar a la venta."
            : "«{$producto->nombre}» quedó desactivado: ya no se puede vender, pero su historial se conserva.");
    }

    private function validar(Request $request, ?Producto $producto = null): array
    {
        $tenant = (int) $request->user()->tenant_id;
        $esDuena = $request->user()->rol === 'dueno';
        $unico = fn (string $col) => Rule::unique('productos', $col)->where('tenant_id', $tenant)->ignore($producto?->id);

        $reglas = [
            'nombre' => 'required|string|max:160',
            'sku' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._\-]+$/', $unico('sku')],
            'codigo_barras' => ['nullable', 'string', 'max:40', 'regex:/^[0-9A-Za-z\-]+$/', $unico('codigo_barras')],
            'precio_clp' => 'required|integer|min:1|max:100000000',
        ];
        if ($esDuena) {
            $reglas['costo_clp'] = 'nullable|integer|min:0|max:100000000';
        }

        $datos = $request->validate($reglas, [
            'sku.unique' => 'Ya existe un producto con ese SKU: ' . $this->existente($tenant, 'sku', $request->input('sku')),
            'codigo_barras.unique' => 'Ya existe un producto con ese código de barras: ' . $this->existente($tenant, 'codigo_barras', $request->input('codigo_barras')),
            'precio_clp.min' => 'El precio debe ser mayor que $0.',
            'precio_clp.integer' => 'El precio va en pesos enteros, sin decimales.',
            'sku.regex' => 'El SKU solo admite letras, números, punto, guion y guion bajo.',
        ]);

        if ($esDuena) {
            $datos['costo_clp'] = (int) ($datos['costo_clp'] ?? 0);
        }
        if (($datos['codigo_barras'] ?? '') === '') {
            $datos['codigo_barras'] = null;
        }

        return $datos;
    }

    /** RF-3.1: el error indica cuál es el producto que ya usa ese SKU o código. */
    private function existente(int $tenant, string $columna, ?string $valor): string
    {
        $p = $valor ? Producto::where('tenant_id', $tenant)->where($columna, $valor)->first(['nombre', 'sku']) : null;

        return $p ? "«{$p->nombre}» ({$p->sku})." : '';
    }
}
