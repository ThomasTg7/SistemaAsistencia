<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule; // Asegúrate de importar Schedule
use Illuminate\Support\Facades\Log;      // Importar Log para los mensajes

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

// ✅ INICIO: Añadir la tarea programada para el reporte por correo (Laravel 11+)
Schedule::command('app:send-scheduled-report')
    ->dailyAt('06:00')               // Ejecutar todos los días a las 6:00 AM
    ->timezone('America/Santiago')   // Establecer la zona horaria (¡Ajusta si es necesario!)
    ->onSuccess(function () {
        Log::info('[Scheduler] El comando app:send-scheduled-report (diario 6 AM) se ejecutó exitosamente.');
    })
    ->onFailure(function () {
        Log::error('[Scheduler] El comando app:send-scheduled-report (diario 6 AM) falló.');
    });
// ✅ FIN: Añadir la tarea programada
