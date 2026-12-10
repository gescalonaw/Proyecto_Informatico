@extends('admin.layout')
@section('titulo', $usuario->exists ? 'Editar usuario' : 'Nuevo usuario')
@section('contenido')
<div class="adm-title">
    <div>
        <h1>{{ $usuario->exists ? 'Editar ' . $usuario->email : 'Nuevo usuario' }}</h1>
        <p>La cajera solo trabaja en las sedes que marques. Dueña/o y encargado/a ven todas.</p>
    </div>
</div>
<div class="card" style="max-width:560px">
    <form method="POST" action="{{ $usuario->exists ? route('admin.usuarios.update', $usuario->id) : route('admin.usuarios.store') }}" class="login-body">
        @csrf
        @if ($usuario->exists) @method('PUT') @endif
        <label>Nombre
            <input class="inp" name="name" value="{{ old('name', $usuario->name) }}" required maxlength="120">
        </label>
        <label>Correo
            <input class="inp" type="email" name="email" value="{{ old('email', $usuario->email) }}" required maxlength="160">
        </label>
        <label>Rol
            <select class="inp" name="rol">
                @foreach ($roles as $k => $v)
                    <option value="{{ $k }}" @selected(old('rol', $usuario->rol) === $k)>{{ $v }}</option>
                @endforeach
            </select>
        </label>
        <fieldset style="border:1px solid #ddd;border-radius:8px;padding:8px 12px">
            <legend>Sedes de la cajera</legend>
            @forelse ($sedes as $s)
                <label class="chk"><input type="checkbox" name="sedes[]" value="{{ $s->id }}"
                    @checked(in_array($s->id, old('sedes', $asignadas)))> {{ $s->nombre }}</label>
            @empty
                <span class="muted">Primero crea una sede.</span>
            @endforelse
        </fieldset>
        <label>{{ $usuario->exists ? 'Nueva clave (déjala vacía para no cambiarla)' : 'Clave inicial (mín. 8, con letras y números)' }}
            <input class="inp" type="password" name="password" autocomplete="new-password" {{ $usuario->exists ? '' : 'required' }}>
        </label>
        <div style="display:flex;gap:8px">
            <button class="btn" type="submit">{{ $usuario->exists ? 'Guardar cambios' : 'Crear usuario' }}</button>
            <a class="btn btn--ghost" href="{{ route('admin.usuarios') }}">Cancelar</a>
        </div>
    </form>
</div>
@endsection
