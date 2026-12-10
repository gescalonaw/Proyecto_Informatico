@use('App\Support\Fmt')
Hola,

Se cerró la caja #{{ $turno->id }} de {!! $sede->nombre !!} ({!! $tenant->nombre !!}) con un descuadre de efectivo
mayor al umbral configurado ({{ Fmt::clp($tenant->umbral_descuadre_clp) }}).

Efectivo esperado: {{ Fmt::clp($turno->esperado_efectivo_clp) }}
Efectivo contado:  {{ Fmt::clp($turno->real_efectivo_clp) }}
Descuadre:         {{ $turno->descuadre_efectivo_clp < 0 ? 'Falta' : 'Sobra' }} {{ Fmt::clp(abs($turno->descuadre_efectivo_clp)) }}
Cierre:            {{ Fmt::fecha($turno->cerrada_en) }}

Detalle del turno: {{ url('/admin/cierres/' . $turno->id) }}

El descuadre es un indicador para revisar, no una prueba de falta de nadie.

POS Multisede
