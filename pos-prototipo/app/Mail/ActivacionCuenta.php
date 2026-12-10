<?php

namespace App\Mail;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\URL;

/** RF-2.1: correo de activación de la cuenta de la dueña/o al registrar un negocio. */
class ActivacionCuenta extends Mailable
{
    public string $enlace;

    public function __construct(public User $user, public Tenant $tenant)
    {
        $this->enlace = URL::temporarySignedRoute('registro.activar', now()->addHours(48),
            ['user' => $user->id, 'hash' => sha1($user->email)]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Activa tu cuenta de {$this->tenant->nombre} en POS Multisede");
    }

    public function content(): Content
    {
        return new Content(text: 'correos.activacion');
    }
}
