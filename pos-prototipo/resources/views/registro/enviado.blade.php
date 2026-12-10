<!DOCTYPE html>
<html lang="es-CL">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Revisa tu correo · POS Multisede</title>
    <link rel="stylesheet" href="{{ asset('pos/css/admin.css') }}?v={{ filemtime(public_path('pos/css/admin.css')) }}">
</head>
<body>
<div class="login-wrap">
    <div class="login-card">
        <div class="login-head">
            <h1>Revisa tu correo</h1>
            <p>Te enviamos un enlace de activación{{ $correo ? ' a ' . $correo : '' }}.</p>
        </div>
        <div class="login-body">
            <p>Abre el enlace (vence en 48 horas) y después ingresa al panel para crear tus sedes, tus usuarios y tu catálogo.</p>
            <p class="muted">En el entorno local (XAMPP) el correo no sale a internet: queda escrito en <span class="mono">storage/logs/laravel.log</span>.</p>
            <a class="btn" href="{{ route('admin.login') }}">Ir al panel</a>
        </div>
    </div>
</div>
</body>
</html>
