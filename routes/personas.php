<?php

use App\Http\Controllers\ConfiguracionTurnosController;
use App\Http\Controllers\TrabajadorController;
use Illuminate\Support\Facades\Route;

Route::middleware('role:admin')->group(function () {
    Route::post('/trabajadores/{trabajador}/baja', [TrabajadorController::class, 'baja'])->name('trabajadores.baja');
    Route::post('/trabajadores/{trabajador}/reactivar', [TrabajadorController::class, 'reactivar'])->name('trabajadores.reactivar');
    Route::get('/configuracion-turnos/baja/{empresa}', [ConfiguracionTurnosController::class, 'resumenBaja'])->name('configuracion.turnos.baja');
});
