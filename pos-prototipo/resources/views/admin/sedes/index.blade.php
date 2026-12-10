@extends('admin.layout')
@section('titulo', 'Sedes')
@use('App\Support\Fmt')
@section('contenido')
<div class="adm-title">
    <div>
        <h1>Sedes</h1>
        <p>{{ $activas }} de {{ $tenant->max_sedes }} sedes activas permitidas por tu plan. Una sede no se borra: se desactiva.</p>
    </div>
    <div class="filtros">
        @if ($activas < $tenant->max_sedes)
            <a class="btn" href="{{ route('admin.sedes.create') }}">+ Nueva sede</a>
        @else
            <span class="muted">Alcanzaste el límite de tu plan.</span>
        @endif
    </div>
</div>
<div class="card">
    <table class="t">
        <thead><tr><th>Sede</th><th>Tipo</th><th>Código</th><th class="num">Ventas</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        @foreach ($sedes as $s)
            <tr>
                <td>{{ $s->nombre }}</td>
                <td>{{ $s->tipo === 'bodega' ? 'Bodega' : 'Tienda' }}</td>
                <td class="mono">{{ $s->codigo ?? '—' }}</td>
                <td class="num">{{ Fmt::num($ventas[$s->id] ?? 0) }}</td>
                <td>@if ($s->activa)<span class="pill pill--ok">Activa</span>@else<span class="pill pill--neg">Desactivada</span>@endif</td>
                <td style="white-space:nowrap">
                    <a class="btn btn--ghost btn--sm" href="{{ route('admin.sedes.edit', $s->id) }}">Editar</a>
                    <form method="POST" action="{{ route('admin.sedes.estado', $s->id) }}" style="display:inline">
                        @csrf
                        <button class="btn btn--ghost btn--sm" type="submit">{{ $s->activa ? 'Desactivar' : 'Reactivar' }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
