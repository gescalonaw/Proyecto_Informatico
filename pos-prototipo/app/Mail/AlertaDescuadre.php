<?php

namespace App\Mail;

use App\Models\Sede;
use App\Models\Tenant;
use App\Models\TurnoCaja;
use App\Models\User;
use App\Support\Auditoria;
use App\Support\Fmt;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Mail;

/**
 * RF-6 / RB-4: si |descuadre| supera el umbral del negocio (CLP 500 por defecto),
 * se avisa por correo al encargado/a y a la dueña/o. La cajera no recibe el monto (RB-10).
 */
class AlertaDescuadre extends Mailable
{
    public function __construct(public TurnoCaja $turno, public Sede $sede, public Tenant $tenant)
    {
    }

    public static function enviarSiCorresponde(TurnoCaja $turno, Sede $sede): void
    {
        $tenant = Tenant::find($sede->tenant_id);
        $descuadre = (int) $turno->descuadre_efectivo_clp;
        if (! $tenant || abs($descuadre) <= (int) $tenant->umbral_descuadre_clp) {
            return;
        }

        $destinos = User::where('tenant_id', $tenant->id)->whereIn('rol', ['dueno', 'encargado'])
            ->where('activo', true)->pluck('email')->all();
        if (! $destinos) {
            return;
        }

        Mail::to($destinos)->send(new self($turno, $sede, $tenant));
        Auditoria::registrar('caja.alerta_descuadre', 'turno_caja', $turno->id,
            ['descuadre' => $descuadre, 'umbral' => (int) $tenant->umbral_descuadre_clp, 'destinatarios' => count($destinos)]);
    }

    public function envelope(): Envelope
    {
        $signo = $this->turno->descuadre_efectivo_clp < 0 ? 'Falta' : 'Sobra';

        return new Envelope(subject: "Descuadre en {$this->sede->nombre}: $signo " . Fmt::clp(abs($this->turno->descuadre_efectivo_clp)));
    }

    public function content(): Content
    {
        return new Content(text: 'correos.alerta_descuadre');
    }
}
