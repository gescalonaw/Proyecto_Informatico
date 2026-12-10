@extends('admin.layout')
@section('titulo', 'Configuración')
@use('App\Support\Fmt')
@section('contenido')
<div class="adm-title">
    <div>
        <h1>Configuración del negocio</h1>
        <p>{{ $tenant->nombre }} · plan con {{ $tenant->max_sedes }} sedes y {{ $tenant->max_usuarios }} usuarios
           · términos aceptados: {{ $tenant->terminos_aceptados_en ? Fmt::fecha($tenant->terminos_aceptados_en) . ' (v' . $tenant->terminos_version . ')' : '—' }}</p>
    </div>
</div>
<div class="card" style="max-width:520px">
    <form method="POST" action="{{ route('admin.configuracion.guardar') }}" class="login-body">
        @csrf
        <label>Umbral de descuadre para avisar por correo (CLP)
            <input class="inp" type="number" name="umbral_descuadre_clp" min="0" step="1" value="{{ old('umbral_descuadre_clp', $tenant->umbral_descuadre_clp) }}" required>
        </label>
        <p class="muted">Si al cerrar una caja el efectivo contado difiere del esperado en más de este monto, se envía un correo a la dueña/o y a los encargados.</p>
        <button class="btn" type="submit">Guardar</button>
    </form>
</div>
@endsection
