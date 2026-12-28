<?php

use App\Respaldos\GestionRespaldos;
use Illuminate\Support\Facades\Schedule;

Schedule::command('respaldos:crear --programado')
    ->dailyAt(GestionRespaldos::HORA)
    ->timezone(GestionRespaldos::ZONA);

Schedule::command('app:send-scheduled-report')
    ->everyMinute()
    ->when(fn () => app()->isProduction());
