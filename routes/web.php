<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PostulacionController;
use App\Http\Controllers\TrabajadorController;
use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\HistorialController;
use App\Http\Controllers\ConfiguracionTurnosController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\TablaAsistenciasController;
use App\Http\Controllers\TurnoController;

/*
|--------------------------------------------------------------------------
| Rutas de Autenticación
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('login', [LoginController::class, 'login']);
});

// La ruta de logout debe ser POST y estar fuera del grupo 'guest'
Route::post('logout', [LoginController::class, 'logout'])->name('logout');


/*
|--------------------------------------------------------------------------
| Rutas Protegidas de la Aplicación
|--------------------------------------------------------------------------
*/
Route::middleware(['auth'])->group(function () {

    Route::redirect('/', '/inicio', 301);

    Route::get('/inicio', [InicioController::class, 'index'])->name('inicio');

    // Rutas para trabajadores (acceso general)
    Route::get('/trabajadores', [TrabajadorController::class, 'index'])->name('trabajadores.index');
    Route::post('/trabajadores', [TrabajadorController::class, 'store'])->name('trabajadores.store');
    Route::get('/trabajadores/{id}', [TrabajadorController::class, 'getTrabajador'])->name('trabajadores.get');

    // Rutas para registro de asistencia (acceso general)
    Route::get('/registro-asistencia', [AsistenciaController::class, 'index'])->name('asistencia.index');
    Route::post('/registro-asistencia', [AsistenciaController::class, 'registrar'])->name('asistencia.registrar');
    Route::get('/asistencia/faltantes', [AsistenciaController::class, 'buscarFaltantes']);

    // Rutas para historial de asistencias (acceso general)
    Route::get('/historial-asistencia', [HistorialController::class, 'index'])->name('historial.index');
    Route::get('/historial-asistencia/detalles', [HistorialController::class, 'obtenerDetalles'])->name('historial.detalles');
    Route::post('/historial-asistencia/calcular', [HistorialController::class, 'calcularAsistencia'])->name('historial.calcular');

    // Ruta de tabla de asistencias (solo lectura para todos)
    Route::get('/historial-asistencia/tabla-asistencias', [TablaAsistenciasController::class, 'index'])->name('tabla.asistencias.index');

    // Ruta de configuración de turnos (solo lectura para todos)
    Route::get('/configuracion-turnos', [ConfiguracionTurnosController::class, 'index'])->name('configuracion.turnos.index');

});


/*
|--------------------------------------------------------------------------
| Rutas Solo para ADMINISTRADOR
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:admin'])->group(function () {

    // ✅ Cambio de contraseña (solo admin)
    Route::post('/password/change', [LoginController::class, 'changePassword'])->name('password.change');

    // ✅ Trabajadores: actualizar y eliminar (solo admin)
    Route::put('/trabajadores/update', [TrabajadorController::class, 'update'])->name('trabajadores.update');
    Route::delete('/trabajadores/destroy', [TrabajadorController::class, 'destroy'])->name('trabajadores.destroy');
    Route::post('/trabajadores/{trabajador}/cambios-turno', [TrabajadorController::class, 'guardarCambioTurno'])->name('trabajadores.cambios.store');
    Route::delete('/trabajadores/{trabajador}/cambios-turno/{cambio}', [TrabajadorController::class, 'eliminarCambioTurno'])->name('trabajadores.cambios.destroy');

    // ✅ Asistencia extraordinaria (solo admin)
    Route::post('/asistencia/registrar-extraordinario', [AsistenciaController::class, 'registrarExtraordinario'])->name('asistencia.registrar.extraordinario');

    // ✅ Historial: exportar Excel (solo admin)
    Route::get('/historial-asistencia/excel', [HistorialController::class, 'generarExcel'])->name('historial.excel');

    // ✅ NUEVAS RUTAS: Backup y Eliminación Total (solo admin)
    Route::get('/historial-asistencia/backup-completo', [HistorialController::class, 'generarExcelBackup'])->name('historial.backup');
    Route::delete('/historial-asistencia/eliminar-todo', [HistorialController::class, 'eliminarTodosLosRegistros'])->name('historial.eliminarTodo');


    // ✅ Tabla de asistencias: editar y eliminar (solo admin)
    Route::put('/historial-asistencia/tabla-asistencias/{id}', [TablaAsistenciasController::class, 'update'])->name('tabla.asistencias.update');
    Route::delete('/historial-asistencia/tabla-asistencias/{id}', [TablaAsistenciasController::class, 'destroy'])->name('tabla.asistencias.destroy');

    // ✅ Configuración de turnos: todas las operaciones de escritura (solo admin)
    Route::post('/turnos', [TurnoController::class, 'store'])->name('turnos.store');
    Route::put('/turnos/{turno}', [TurnoController::class, 'update'])->name('turnos.update');
    Route::post('/turnos/{turno}/estado', [TurnoController::class, 'estado'])->name('turnos.estado');
    Route::post('/empresas/{empresa}/copiar-turnos', [TurnoController::class, 'copiar'])->name('turnos.copiar');
    Route::post('/configuracion-turnos/crear-empresa', [ConfiguracionTurnosController::class, 'crearEmpresa'])->name('configuracion.turnos.crear');
    Route::post('/configuracion-turnos/desactivar/{empresa}', [ConfiguracionTurnosController::class, 'desactivarEmpresa'])->name('configuracion.turnos.desactivar');
    Route::post('/configuracion-turnos/reactivar/{empresa}', [ConfiguracionTurnosController::class, 'reactivarEmpresa'])->name('configuracion.turnos.reactivar');

});
