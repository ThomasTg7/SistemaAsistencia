<?php

namespace App\Notifications;

use App\Asistencia\VentanaTurno;
use App\Models\Ajustes;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class RecuperarClave extends ResetPassword
{
    protected function buildMailMessage($url): MailMessage
    {
        $ahora = CarbonImmutable::now(VentanaTurno::ZONA);
        $vence = $ahora->addMinutes((int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire'))->format('H:i');

        return (new MailMessage)
            ->subject('Recupera tu contraseña de '.Ajustes::NOMBRE)
            ->action('Elegir contraseña', $url)
            ->view(['emails.enlace', 'emails.texto.enlace'], [
                'titulo' => 'Recupera tu contraseña',
                'previa' => "Elige una nueva antes de las {$vence}.",
                'texto' => 'Recibimos una solicitud para cambiar la contraseña de tu cuenta. Elige una nueva con este botón.',
                'enviado' => $ahora->format('H:i'),
                'vence' => $vence,
                'nota' => 'El enlace se puede usar una sola vez. Si no lo pediste, ignora este mensaje y tu contraseña seguirá igual.',
            ]);
    }
}
