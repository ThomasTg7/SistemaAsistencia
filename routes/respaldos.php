<?php

use App\Http\Controllers\RespaldosController;
use Illuminate\Support\Facades\Route;

Route::prefix('respaldos')->name('respaldos.')->middleware(['auth', 'can:administrar'])->group(function () {
    Route::get('/', [RespaldosController::class, 'index'])->name('index');
    Route::post('/', [RespaldosController::class, 'crear'])->name('crear');
    Route::put('/retencion', [RespaldosController::class, 'retencion'])->name('retencion');
    Route::post('/{respaldo}/descargar', [RespaldosController::class, 'descargar'])
        ->whereNumber('respaldo')->middleware('throttle:5,1')->name('descargar');
});
