<?php

use App\Http\Controllers\ConfiguracionTurnosController;
use App\Http\Controllers\LotePersonasController;
use App\Http\Controllers\TrabajadorController;
use Illuminate\Support\Facades\Route;

Route::middleware('can:personas.estado')->group(function () {
    Route::post('/trabajadores/{trabajador}/baja', [TrabajadorController::class, 'baja'])->name('trabajadores.baja');
    Route::post('/trabajadores/{trabajador}/reactivar', [TrabajadorController::class, 'reactivar'])->name('trabajadores.reactivar');
});

Route::middleware('can:personas.turnos')->group(function () {
    Route::put('/trabajadores/{trabajador}/turno-habitual', [TrabajadorController::class, 'turnoHabitual'])->name('trabajadores.turno.habitual');
    Route::put('/trabajadores/{trabajador}/trasladar', [TrabajadorController::class, 'trasladar'])
        ->middleware('can:personas.editar')->name('trabajadores.trasladar');
});

Route::middleware('can:administrar')->group(function () {
    Route::get('/configuracion-turnos/baja/{empresa}', [ConfiguracionTurnosController::class, 'resumenBaja'])->name('configuracion.turnos.baja');
    Route::put('/configuracion-turnos/empresas/{empresa}', [ConfiguracionTurnosController::class, 'editarEmpresa'])->name('configuracion.turnos.empresa.editar');
});

Route::middleware('can:personas.ver')->prefix('/trabajadores/lotes')->name('trabajadores.lotes.')->group(function () {
    Route::post('/previsualizar', [LotePersonasController::class, 'vista'])->name('vista');
    Route::post('/confirmar', [LotePersonasController::class, 'confirmar'])->name('confirmar');
});
