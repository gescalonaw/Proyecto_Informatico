@extends('admin.layout')
@section('titulo', 'Auditoría')
@use('App\Support\Fmt')
@section('contenido')
<div class="adm-title">
    <div>
        <h1>Auditoría</h1>
        <p>Quién hizo qué y cuándo. Registro de solo lectura: no se puede editar ni borrar.</p>
    </div>
    <form class="filtros" method="GET">
        <select name="accion" onchange="this.form.submit()">
            <option value="">Todos los eventos</option>
            @foreach ($grupos as $k => $v)
                <option value="{{ $k }}" @selected($accion === $k)>{{ $v }}</option>
            @endforeach
        </select>
        <noscript><button class="btn">Ver</button></noscript>
    </form>
</div>
<div class="card">
    @if ($eventos->isEmpty())
        <p class="muted">Sin eventos registrados.</p>
    @else
    <table class="t">
        <thead><tr><th>Fecha</th><th>Evento</th><th>Quién</th><th>Sobre</th><th>Detalle</th><th>IP</th></tr></thead>
        <tbody>
        @foreach ($eventos as $e)
            <tr>
                <td>{{ Fmt::fecha($e->created_at, 'd/m/Y H:i:s') }}</td>
                <td>{{ $etiqueta($e->accion) }}</td>
                <td>{{ $e->usuario ?? '—' }}</td>
                <td class="mono">{{ $e->entidad ? $e->entidad . ($e->entidad_id ? ' #' . $e->entidad_id : '') : '—' }}</td>
                <td class="mono" style="max-width:420px;word-break:break-word">{{ $e->detalle }}</td>
                <td class="mono">{{ $e->ip }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="paginacion">
        <span>{{ $eventos->firstItem() }}–{{ $eventos->lastItem() }} de {{ Fmt::num($eventos->total()) }}</span>
        @if ($eventos->previousPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $eventos->previousPageUrl() }}">← Anterior</a>@endif
        @if ($eventos->nextPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $eventos->nextPageUrl() }}">Siguiente →</a>@endif
    </div>
    @endif
</div>
@endsection
