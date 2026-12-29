<?php

namespace App\Mail;

use App\Models\Ajustes;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Comprueba que el correo llega, sin adjuntos ni datos personales. */
class PruebaMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Prueba de correo de '.Ajustes::NOMBRE);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.prueba', text: 'emails.texto.prueba', with: ['titulo' => 'El correo llega bien']);
    }
}
