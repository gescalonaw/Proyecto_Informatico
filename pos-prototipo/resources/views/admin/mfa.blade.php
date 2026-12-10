<!DOCTYPE html>
<html lang="es-CL">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificación · POS Multisede</title>
    <link rel="stylesheet" href="{{ asset('pos/css/admin.css') }}?v={{ filemtime(public_path('pos/css/admin.css')) }}">
</head>
<body>
<div class="login-wrap">
    <form class="login-card" method="POST" action="{{ route('admin.mfa.post') }}">
        @csrf
        <div class="login-head">
            <h1>Verificación en dos pasos</h1>
            <p>Ingresa el código de 6 dígitos de tu app de autenticación</p>
        </div>
        <div class="login-body">
            @if ($errors->any())
                <div class="alerta alerta--err" style="margin:0">{{ $errors->first() }}</div>
            @endif
            <label>Código
                <input class="inp" type="text" name="codigo" inputmode="numeric" autocomplete="one-time-code"
                       maxlength="6" pattern="[0-9]{6}" required autofocus>
            </label>
            <button class="btn" type="submit">Verificar</button>
        </div>
        <div class="login-foot"><a href="{{ route('admin.login') }}">Volver</a></div>
    </form>
</div>
</body>
</html>
