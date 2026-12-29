<?php

namespace App\Notifications;

use App\Asistencia\VentanaTurno;
use App\Models\Ajustes;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConfirmarCorreo extends Notification
{
    public function __construct(public readonly string $url, public readonly CarbonInterface $vence) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirma tu correo en '.Ajustes::NOMBRE)
            ->action('Confirmar correo', $this->url)
            ->view(['emails.enlace', 'emails.texto.enlace'], [
                'titulo' => 'Confirma tu correo',
                'previa' => 'Así podrás recuperar tu cuenta si olvidas la contraseña.',
                'texto' => 'Usaremos esta dirección para enviarte el enlace de recuperación si olvidas tu contraseña.',
                'enviado' => CarbonImmutable::now(VentanaTurno::ZONA)->format('H:i'),
                'vence' => $this->vence->copy()->setTimezone(VentanaTurno::ZONA)->format('H:i'),
                'nota' => 'Si no pediste este cambio, ignora este mensaje.',
            ]);
    }
}
