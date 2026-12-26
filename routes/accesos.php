<?php

use App\Http\Controllers\Accesos\CuentaController;
use App\Http\Controllers\Accesos\RolController;
use App\Http\Controllers\Accesos\UsuarioController;
use App\Http\Controllers\Auth\LoginController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login']);
});

Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/cuenta', [CuentaController::class, 'index'])->name('cuenta');
    Route::post('/password/change', [LoginController::class, 'changePassword'])->name('password.change');
});

Route::middleware(['auth', 'can:administrar'])->group(function () {
    Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
    Route::get('/usuarios/nuevo', [UsuarioController::class, 'create'])->name('usuarios.create');
    Route::get('/usuarios/editar', [UsuarioController::class, 'edit'])->name('usuarios.edit');
    Route::post('/usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
    Route::put('/usuarios', [UsuarioController::class, 'update'])->name('usuarios.update');
    Route::post('/usuarios/estado', [UsuarioController::class, 'estado'])->name('usuarios.estado');

    Route::get('/roles', [RolController::class, 'index'])->name('roles.index');
    Route::get('/roles/nuevo', [RolController::class, 'create'])->name('roles.create');
    Route::get('/roles/{rol}/editar', [RolController::class, 'edit'])->name('roles.edit');
    Route::post('/roles', [RolController::class, 'store'])->name('roles.store');
    Route::put('/roles/{rol}', [RolController::class, 'update'])->name('roles.update');
    Route::delete('/roles/{rol}', [RolController::class, 'destroy'])->name('roles.destroy');
});
