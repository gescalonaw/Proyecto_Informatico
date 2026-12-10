@extends('admin.layout')
@section('titulo', $producto->exists ? 'Editar producto' : 'Nuevo producto')
@section('contenido')
<div class="adm-title">
    <div>
        <h1>{{ $producto->exists ? 'Editar «' . $producto->nombre . '»' : 'Nuevo producto' }}</h1>
        <p>{{ $producto->exists ? 'Los cambios de precio quedan en la auditoría.' : 'Queda disponible en todas las sedes con stock 0; después se carga stock en Inventario.' }}</p>
    </div>
</div>
<div class="card" style="max-width:560px">
    <form method="POST" action="{{ $producto->exists ? route('admin.productos.update', $producto->id) : route('admin.productos.store') }}" class="login-body">
        @csrf
        @if ($producto->exists) @method('PUT') @endif
        <label>Nombre
            <input class="inp" name="nombre" value="{{ old('nombre', $producto->nombre) }}" required maxlength="160">
        </label>
        <label>SKU (código interno, único en tu negocio)
            <input class="inp" name="sku" value="{{ old('sku', $producto->sku) }}" required maxlength="40">
        </label>
        <label>Código de barras (opcional, único en tu negocio)
            <input class="inp" name="codigo_barras" value="{{ old('codigo_barras', $producto->codigo_barras) }}" maxlength="40" inputmode="numeric">
        </label>
        <label>Precio de venta (CLP, sin decimales)
            <input class="inp" type="number" name="precio_clp" min="1" step="1" value="{{ old('precio_clp', $producto->precio_clp) }}" required>
        </label>
        @if ($verCosto)
            <label>Costo (CLP; solo lo ves tú)
                <input class="inp" type="number" name="costo_clp" min="0" step="1" value="{{ old('costo_clp', $producto->costo_clp ?? 0) }}">
            </label>
        @endif
        <div style="display:flex;gap:8px">
            <button class="btn" type="submit">{{ $producto->exists ? 'Guardar cambios' : 'Crear producto' }}</button>
            <a class="btn btn--ghost" href="{{ route('admin.productos') }}">Cancelar</a>
        </div>
    </form>
</div>
@endsection
