<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class RecuperarClave extends ResetPassword
{
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Recupera tu contraseña')
            ->greeting('Hola')
            ->line('Recibimos una solicitud para recuperar tu contraseña.')
            ->action('Elegir contraseña', $url)
            ->line('Este enlace vence en '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').' minutos y se puede usar una sola vez.')
            ->line('Si no solicitaste recuperar tu contraseña, puedes ignorar este mensaje.');
    }
}
