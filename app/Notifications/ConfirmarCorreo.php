<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmarCorreo extends Notification
{
    public function __construct(public readonly string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirma tu correo de recuperación')
            ->greeting('Hola')
            ->line('Confirma esta dirección para recibir enlaces de recuperación de tu cuenta.')
            ->action('Confirmar correo', $this->url)
            ->line('El enlace vence en 60 minutos. Si no solicitaste este cambio, puedes ignorar el mensaje.');
    }
}
