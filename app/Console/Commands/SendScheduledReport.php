<?php

namespace App\Console\Commands;

use App\Asistencia\AdjuntoAsistencia;
use App\Asistencia\VentanaTurno;
use App\Mail\ScheduledReportMail;
use App\Models\Jornada;
use App\Models\ScheduledReportConfig;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

class SendScheduledReport extends Command
{
    protected $signature = 'app:send-scheduled-report';

    protected $description = 'Envía solo las jornadas pendientes a la hora configurada';

    public function handle(AdjuntoAsistencia $adjunto): int
    {
        return (int) Cache::lock('correo-asistencia', 900)->get(function () use ($adjunto) {
            $config = ScheduledReportConfig::actual();
            $ahora = CarbonImmutable::now(VentanaTurno::ZONA);
            $dia = $ahora->toDateString();
            if (! $config->activo || $config->en_proceso || $config->ultimo_dia === $dia
                || $config->hora > $ahora->format('H:i')
                || ($config->error && (! $config->reintentar_at || $config->reintentar_at > $ahora))) {
                return self::SUCCESS;
            }

            $pendientes = Jornada::whereNotNull('reporte_pendiente')->where('fecha', '<', $dia);
            // Esperar al cierre del último turno nocturno de la fecha anterior.
            if ((clone $pendientes)->where('cierra_at', '>=', $ahora->utc()->startOfMinute()->toDateTimeString())->exists()) {
                return self::SUCCESS;
            }
            $filas = $pendientes->with(['empresa', 'turno', 'trabajador'])->withCount('correcciones')
                ->orderBy('fecha')->orderBy('id')->get();
            if ($filas->isEmpty()) {
                $config->ultimo_dia = $dia;
                $config->limpiarError();
                $config->save();

                return self::SUCCESS;
            }

            try {
                if (! app()->environment('testing') && config('mail.default') !== 'smtp') {
                    throw new \RuntimeException;
                }
                $zip = $adjunto->generar($filas, $ahora);
            } catch (Throwable) {
                $config->error = 'No se pudo preparar el adjunto. Revisa el servicio de correo.';
                $config->reintentar_at = null;
                $config->save();

                return self::FAILURE;
            }
            // Conectar no entrega nada: si falla aquí, se puede reintentar sin riesgo de duplicar.
            try {
                $transporte = Mail::mailer()->getSymfonyTransport();
                if ($transporte instanceof SmtpTransport) {
                    $transporte->start();
                }
            } catch (Throwable) {
                $config->fallar('No se pudo conectar con el servidor de correo.', $ahora);

                return self::FAILURE;
            }
            // Persistir antes de entregar el mensaje. Una interrupción desde aquí exige revisar el envío.
            $config->en_proceso = ['inicio' => $ahora->toIso8601String(), 'versiones' => $filas->pluck('reporte_pendiente')->all()];
            $config->save();
            try {
                $envio = Mail::to($config->correo)->send(new ScheduledReportMail($zip, $dia, $filas->count()));
                if (! $envio) {
                    return self::FAILURE;
                }
            } catch (UnexpectedResponseException $e) {
                if ($e->getCode() >= 400 && $e->getCode() < 600) {
                    $config->fallar('El servidor rechazó el envío. Revisa la dirección y el servicio de correo.', $ahora, $e->getCode() < 500);
                }

                return self::FAILURE;
            } catch (Throwable) {
                return self::FAILURE;
            }
            $config->confirmar();

            return self::SUCCESS;
        });
    }
}
