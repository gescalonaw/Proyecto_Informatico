<!DOCTYPE html>
<html lang="es-CL">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar negocio · POS Multisede</title>
    <link rel="stylesheet" href="{{ asset('pos/css/admin.css') }}?v={{ filemtime(public_path('pos/css/admin.css')) }}">
</head>
<body>
<div class="login-wrap">
    <form class="login-card" method="POST" action="{{ route('registro.post') }}" style="max-width:460px">
        @csrf
        <div class="login-head">
            <h1>Registra tu negocio</h1>
            <p>Ventas, caja compartida e inventario para tus sedes</p>
        </div>
        <div class="login-body">
            @if ($errors->any())
                <div class="alerta alerta--err" style="margin:0">{{ $errors->first() }}</div>
            @endif
            <label>Nombre del negocio
                <input class="inp" name="negocio" value="{{ old('negocio') }}" required maxlength="120" autofocus>
            </label>
            <label>Tu nombre
                <input class="inp" name="nombre" value="{{ old('nombre') }}" required maxlength="120">
            </label>
            <label>Correo (será tu usuario de dueña/o)
                <input class="inp" type="email" name="email" value="{{ old('email') }}" required maxlength="160" autocomplete="username">
            </label>
            <label>Clave (mín. 8, con letras y números)
                <input class="inp" type="password" name="password" required autocomplete="new-password">
            </label>
            <label>Repite la clave
                <input class="inp" type="password" name="password_confirmation" required autocomplete="new-password">
            </label>
            <label class="chk"><input type="checkbox" name="terminos" value="1" @checked(old('terminos')) required>
                Acepto los términos del servicio y la política de privacidad (v{{ $version }}).
                Solo se tratan nombre, correo y rol de los usuarios del negocio; no se guardan datos de tus clientes.</label>
            <button class="btn" type="submit">Crear cuenta</button>
        </div>
        <div class="login-foot">¿Ya tienes cuenta? <a href="{{ route('admin.login') }}">Ingresar al panel</a></div>
    </form>
</div>
</body>
</html>
