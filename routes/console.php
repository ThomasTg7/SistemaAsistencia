<?php

use App\Respaldos\GestionRespaldos;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Schedule::command('respaldos:crear --programado')
    ->dailyAt(GestionRespaldos::HORA)
    ->timezone(GestionRespaldos::ZONA);

Schedule::command('app:send-scheduled-report')
    ->when(fn () => app()->isProduction())
    ->dailyAt('06:00')
    ->timezone('America/Santiago')
    ->onSuccess(function () {
        Log::info('[Scheduler] El comando app:send-scheduled-report (diario 6 AM) se ejecutó exitosamente.');
    })
    ->onFailure(function () {
        Log::error('[Scheduler] El comando app:send-scheduled-report (diario 6 AM) falló.');
    });
