@extends('admin.layout')
@section('titulo', 'Usuarios')
@section('contenido')
<div class="adm-title">
    <div>
        <h1>Usuarios</h1>
        <p>{{ $activos }} de {{ $tenant->max_usuarios }} usuarios activos permitidos por tu plan. Un usuario con ventas no se borra: se desactiva.</p>
    </div>
    <div class="filtros">
        @if ($activos < $tenant->max_usuarios)
            <a class="btn" href="{{ route('admin.usuarios.create') }}">+ Nuevo usuario</a>
        @else
            <span class="muted">Alcanzaste el límite de tu plan.</span>
        @endif
    </div>
</div>
<div class="card">
    <table class="t">
        <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Sedes</th><th>MFA</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        @foreach ($usuarios as $u)
            <tr>
                <td>{{ $u->name }}</td>
                <td class="mono">{{ $u->email }}</td>
                <td>{{ $roles[$u->rol] ?? $u->rol }}</td>
                <td>{{ $u->rol === 'cajera' ? ($asignaciones[$u->id] ?? 'Sin sede') : 'Todas' }}</td>
                <td>{{ $u->mfa_activo ? 'Sí' : '—' }}</td>
                <td>@if ($u->activo)<span class="pill pill--ok">Activo</span>@else<span class="pill pill--neg">Desactivado</span>@endif</td>
                <td style="white-space:nowrap">
                    <a class="btn btn--ghost btn--sm" href="{{ route('admin.usuarios.edit', $u->id) }}">Editar</a>
                    @if ($u->id !== $usuarioPanel->id)
                    <form method="POST" action="{{ route('admin.usuarios.estado', $u->id) }}" style="display:inline">
                        @csrf
                        <button class="btn btn--ghost btn--sm" type="submit">{{ $u->activo ? 'Desactivar' : 'Reactivar' }}</button>
                    </form>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
