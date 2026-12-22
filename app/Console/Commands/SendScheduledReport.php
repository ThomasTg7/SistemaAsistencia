<?php

namespace App\Console\Commands;

use App\Asistencia\ReporteAsistencia;
use App\Asistencia\VentanaTurno;
use App\Mail\ScheduledReportMail;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

class SendScheduledReport extends Command
{
    protected $signature = 'app:send-scheduled-report';

    protected $description = 'Envía por correo el Excel completo de asistencia.';

    public function handle(ReporteAsistencia $reporte): int
    {
        $destino = config('mail.reporte_destino');
        if (! filter_var($destino, FILTER_VALIDATE_EMAIL)) {
            $this->error('REPORTE_DESTINO no es un correo válido.');

            return self::FAILURE;
        }

        ini_set('memory_limit', '512M');
        $carpeta = storage_path('app/temp');
        $archivo = $carpeta.'/reporte_'.uniqid().'.xlsx';

        try {
            File::ensureDirectoryExists($carpeta);
            (new Xlsx($reporte->excel()))->save($archivo);
            $fecha = CarbonImmutable::now(VentanaTurno::ZONA)->toDateString();
            Mail::to($destino)->send(new ScheduledReportMail($archivo, "Reporte_Asistencia_Completo_{$fecha}.xlsx"));
        } catch (Throwable $e) {
            report($e);
            $this->error('No se pudo enviar el reporte. Revisa el log.');

            return self::FAILURE;
        } finally {
            File::delete($archivo);
        }

        $this->info('Reporte enviado.');

        return self::SUCCESS;
    }
}
