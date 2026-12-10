@extends('admin.layout')
@section('titulo', 'Seguridad')
@section('contenido')
<div class="adm-title">
    <div>
        <h1>Verificación en dos pasos</h1>
        <p>Además de la clave, el ingreso pide un código de 6 dígitos que genera una app en tu teléfono.
           @if ($obligatorio) Para la dueña/o es obligatoria. @endif</p>
    </div>
</div>
<div class="card" style="max-width:640px">
    @if ($user->mfa_activo)
        <p><span class="pill pill--ok">Activada</span> Tu cuenta pide el código de tu app en cada ingreso, en el panel y en el POS.</p>
        @unless ($obligatorio)
            <form method="POST" action="{{ route('admin.seguridad.desactivar') }}" class="login-body">
                @csrf
                <label>Confirma con tu clave para desactivarla
                    <input class="inp" type="password" name="password" required autocomplete="current-password">
                </label>
                <button class="btn btn--ghost" type="submit">Desactivar</button>
            </form>
        @endunless
    @else
        <ol>
            <li>Instala Google Authenticator o Microsoft Authenticator en tu teléfono.</li>
            <li>En la app, elige «Ingresar una clave de configuración» y copia esta clave
                (cuenta: <span class="mono">{{ $user->email }}</span>, tipo: basada en tiempo):
                <p class="mono" style="font-size:1.25em;letter-spacing:1px;margin:8px 0">{{ \App\Support\Totp::legible($secreto) }}</p>
                <details><summary class="muted">Enlace otpauth (para generar un QR)</summary><p class="mono" style="word-break:break-all">{{ $uri }}</p></details>
            </li>
            <li>Escribe el código de 6 dígitos que muestra la app:</li>
        </ol>
        <form method="POST" action="{{ route('admin.seguridad.activar') }}" class="login-body">
            @csrf
            <input class="inp" type="text" name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required placeholder="123456">
            <button class="btn" type="submit">Activar</button>
        </form>
    @endif
</div>
@endsection
