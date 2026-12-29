<?php

use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\ConfiguracionTurnosController;
use App\Http\Controllers\HistorialController;
use App\Http\Controllers\ImportarPersonasController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\JornadaController;
use App\Http\Controllers\ReinicioController;
use App\Http\Controllers\TrabajadorController;
use App\Http\Controllers\TurnoController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/accesos.php';
require __DIR__.'/respaldos.php';

Route::middleware('auth')->group(function () {
    require __DIR__.'/personas.php';

    Route::redirect('/', '/inicio', 301);
    Route::get('/inicio', [InicioController::class, 'index'])->name('inicio');
    Route::get('/ayuda', [ConfiguracionController::class, 'ayuda'])->name('ayuda');
    Route::middleware('can:administrar')->group(function () {
        Route::get('/configuracion/correo', [\App\Http\Controllers\ReporteCorreoController::class, 'index'])->name('ajustes.correo');
        Route::post('/configuracion/correo', [\App\Http\Controllers\ReporteCorreoController::class, 'guardar'])->middleware('throttle:5,1')->name('ajustes.correo.guardar');
        Route::post('/configuracion/correo/recuperacion', [\App\Http\Controllers\ReporteCorreoController::class, 'usarRecuperacion'])->middleware('throttle:5,1,correo-recuperacion')->name('ajustes.correo.recuperacion');
        Route::view('/mas', 'mas')->name('mas');
        Route::view('/configuracion', 'ajustes')->name('ajustes');
        Route::post('/configuracion', [ConfiguracionController::class, 'guardar'])->name('ajustes.guardar');
        Route::get('/configuracion/borrar', [ReinicioController::class, 'revisar'])->name('ajustes.revisar');
        Route::post('/configuracion/borrar', [ReinicioController::class, 'borrar'])->middleware('throttle:5,1')->name('ajustes.borrar');
        Route::post('/guia/finalizar', [ConfiguracionController::class, 'finalizar'])->name('guia.finalizar');
        Route::get('/actividad', [ConfiguracionController::class, 'actividad'])->name('actividad');
        Route::post('/temporadas', [ConfiguracionController::class, 'temporada'])->name('temporadas.store');
    });

    Route::get('/trabajadores', [TrabajadorController::class, 'index'])->name('trabajadores.index')->middleware('can:personas.ver');
    Route::post('/trabajadores', [TrabajadorController::class, 'store'])->name('trabajadores.store')->middleware('can:personas.crear');
    Route::get('/trabajadores/{id}', [TrabajadorController::class, 'getTrabajador'])->whereNumber('id')->name('trabajadores.get')->middleware('can:personas.editar');
    Route::get('/trabajadores/{trabajador}/ficha', [TrabajadorController::class, 'ficha'])->name('trabajadores.ficha')->middleware('can:personas.ver');
    Route::get('/trabajadores/{trabajador}/qr', [TrabajadorController::class, 'qr'])->name('trabajadores.qr')->middleware('can:personas.credenciales');
    Route::get('/registro-asistencia', [AsistenciaController::class, 'index'])->name('asistencia.index')->middleware('can:asistencia.marcar');
    Route::post('/registro-asistencia', [AsistenciaController::class, 'registrar'])->name('asistencia.registrar')->middleware('can:asistencia.marcar');
    Route::get('/asistencia/confirmacion/{operacion}', [AsistenciaController::class, 'confirmar'])->whereUuid('operacion')->middleware('can:asistencia.marcar');
    Route::get('/asistencia/faltantes', [AsistenciaController::class, 'buscarFaltantes'])->middleware('can:asistencia.faltantes');
    Route::get('/historial-asistencia', [HistorialController::class, 'index'])->name('historial.index')->middleware('can:historial.ver');
    Route::redirect('/historial-asistencia/tabla-asistencias', '/historial-asistencia')->middleware('can:historial.ver'); // Dirección antigua
    Route::get('/configuracion-turnos', [ConfiguracionTurnosController::class, 'index'])->name('configuracion.turnos.index')->middleware('can:turnos.ver');
    Route::get('/trabajadores/plantilla', [ImportarPersonasController::class, 'plantilla'])->name('trabajadores.plantilla')->middleware('can:personas.importar');
    Route::post('/trabajadores/importar', [ImportarPersonasController::class, 'importar'])->name('trabajadores.importar')->middleware('can:personas.importar');
    Route::put('/trabajadores/update', [TrabajadorController::class, 'update'])->name('trabajadores.update')->middleware('can:personas.editar');
    Route::post('/trabajadores/{trabajador}/cambios-turno', [TrabajadorController::class, 'guardarCambioTurno'])->name('trabajadores.cambios.store')->middleware('can:personas.turnos');
    Route::post('/asistencia/registrar-extraordinario', [AsistenciaController::class, 'registrarExtraordinario'])->name('asistencia.registrar.extraordinario')->middleware('can:asistencia.extraordinaria');
    Route::get('/historial-asistencia/excel', [HistorialController::class, 'generarExcel'])->name('historial.excel')->middleware('can:historial.exportar');
    Route::post('/historial-asistencia/correo', [HistorialController::class, 'enviarCorreo'])
        ->middleware(['can:historial.exportar', 'can:administrar', 'throttle:5,1,historial-correo'])->name('historial.correo');
    Route::put('/jornadas/{jornada}', [JornadaController::class, 'update'])->name('jornadas.update')->middleware('can:historial.corregir');
    Route::post('/jornadas/{jornada}/anular', [JornadaController::class, 'anular'])->name('jornadas.anular')->middleware('can:historial.anular');
    Route::post('/turnos', [TurnoController::class, 'store'])->name('turnos.store')->middleware('can:turnos.gestionar');
    Route::put('/turnos/{turno}', [TurnoController::class, 'update'])->name('turnos.update')->middleware('can:turnos.gestionar');
    Route::post('/turnos/{turno}/estado', [TurnoController::class, 'estado'])->name('turnos.estado')->middleware('can:turnos.gestionar');
    Route::post('/empresas/{empresa}/copiar-turnos', [TurnoController::class, 'copiar'])->name('turnos.copiar')->middleware('can:turnos.gestionar');
    Route::post('/configuracion-turnos/crear-empresa', [ConfiguracionTurnosController::class, 'crearEmpresa'])->name('configuracion.turnos.crear')->middleware('can:administrar');
    Route::post('/configuracion-turnos/desactivar/{empresa}', [ConfiguracionTurnosController::class, 'desactivarEmpresa'])->name('configuracion.turnos.desactivar')->middleware('can:administrar');
    Route::post('/configuracion-turnos/reactivar/{empresa}', [ConfiguracionTurnosController::class, 'reactivarEmpresa'])->name('configuracion.turnos.reactivar')->middleware('can:administrar');
    Route::delete('/trabajadores/{trabajador}/cambios-turno/{cambio}', [TrabajadorController::class, 'eliminarCambioTurno'])->name('trabajadores.cambios.destroy')->middleware('can:personas.turnos');
});

Route::get('/identidad/logo', [ConfiguracionController::class, 'logo'])->name('identidad.logo');
