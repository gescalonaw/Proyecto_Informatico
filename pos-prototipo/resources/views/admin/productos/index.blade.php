@extends('admin.layout')
@section('titulo', 'Productos')
@use('App\Support\Fmt')
@section('contenido')
<div class="adm-title">
    <div>
        <h1>Productos</h1>
        <p>{{ Fmt::num($productos->total()) }} productos · un producto con ventas no se borra: se desactiva.</p>
    </div>
    <form class="filtros" method="GET">
        <select name="estado" onchange="this.form.submit()">
            <option value="activos" @selected($estado === 'activos')>Activos</option>
            <option value="inactivos" @selected($estado === 'inactivos')>Desactivados</option>
            <option value="todos" @selected($estado === 'todos')>Todos</option>
        </select>
        <input type="search" name="q" value="{{ $q }}" placeholder="Nombre, SKU o código">
        <button class="btn" type="submit">Buscar</button>
        <a class="btn" href="{{ route('admin.productos.create') }}">+ Nuevo producto</a>
    </form>
</div>

<div class="card">
    @if ($productos->isEmpty())
        <p class="muted">No hay productos que coincidan.</p>
    @else
    <table class="t">
        <thead><tr>
            <th>Producto</th><th>SKU</th><th>Código de barras</th><th class="num">Precio</th>
            @if ($verCosto)<th class="num">Costo</th>@endif
            <th>Estado</th><th></th>
        </tr></thead>
        <tbody>
        @foreach ($productos as $p)
            <tr>
                <td>{{ $p->nombre }}</td>
                <td class="mono">{{ $p->sku }}</td>
                <td class="mono">{{ $p->codigo_barras ?? '—' }}</td>
                <td class="num">{{ Fmt::clp($p->precio_clp) }}</td>
                @if ($verCosto)<td class="num">{{ Fmt::clp($p->costo_clp) }}</td>@endif
                <td>@if ($p->activo)<span class="pill pill--ok">Activo</span>@else<span class="pill pill--neg">Desactivado</span>@endif</td>
                <td style="white-space:nowrap">
                    <a class="btn btn--ghost btn--sm" href="{{ route('admin.productos.edit', $p->id) }}">Editar</a>
                    <form method="POST" action="{{ route('admin.productos.estado', $p->id) }}" style="display:inline">
                        @csrf
                        <button class="btn btn--ghost btn--sm" type="submit">{{ $p->activo ? 'Desactivar' : 'Reactivar' }}</button>
                    </form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="paginacion">
        <span>{{ $productos->firstItem() }}–{{ $productos->lastItem() }} de {{ Fmt::num($productos->total()) }}</span>
        @if ($productos->previousPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $productos->previousPageUrl() }}">← Anterior</a>@endif
        @if ($productos->nextPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $productos->nextPageUrl() }}">Siguiente →</a>@endif
    </div>
    @endif
</div>
@endsection
