@extends('admin.layout')
@section('titulo', $sede->exists ? 'Editar sede' : 'Nueva sede')
@section('contenido')
<div class="adm-title">
    <div>
        <h1>{{ $sede->exists ? 'Editar «' . $sede->nombre . '»' : 'Nueva sede' }}</h1>
        <p>Las tiendas aparecen en el login del POS; la bodega guarda stock pero no vende.</p>
    </div>
</div>
<div class="card" style="max-width:520px">
    <form method="POST" action="{{ $sede->exists ? route('admin.sedes.update', $sede->id) : route('admin.sedes.store') }}" class="login-body">
        @csrf
        @if ($sede->exists) @method('PUT') @endif
        <label>Nombre
            <input class="inp" name="nombre" value="{{ old('nombre', $sede->nombre) }}" required maxlength="100">
        </label>
        <label>Tipo
            <select class="inp" name="tipo">
                <option value="tienda" @selected(old('tipo', $sede->tipo) === 'tienda')>Tienda (vende)</option>
                <option value="bodega" @selected(old('tipo', $sede->tipo) === 'bodega')>Bodega (no vende)</option>
            </select>
        </label>
        <label>Código corto (opcional, ej. CEN)
            <input class="inp" name="codigo" value="{{ old('codigo', $sede->codigo) }}" maxlength="20">
        </label>
        <div style="display:flex;gap:8px">
            <button class="btn" type="submit">{{ $sede->exists ? 'Guardar cambios' : 'Crear sede' }}</button>
            <a class="btn btn--ghost" href="{{ route('admin.sedes') }}">Cancelar</a>
        </div>
    </form>
</div>
@endsection
