Hola {!! $user->name !!},

Registraste el negocio «{!! $tenant->nombre !!}» en POS Multisede.
Para activar tu cuenta, abre este enlace (vence en 48 horas):

{!! $enlace !!}

Después podrás entrar al panel, crear tus sedes, tus usuarios y tu catálogo.
Tu pantalla de caja estará en: {{ url('/pos/' . $tenant->slug) }}

Si no fuiste tú, ignora este correo.

POS Multisede
