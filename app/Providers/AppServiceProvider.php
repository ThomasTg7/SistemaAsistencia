<?php

namespace App\Providers;

use App\Models\Usuario;
use App\Support\CatalogoPermisos;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('administrar', fn (Usuario $usuario): bool => $usuario->activo && $usuario->isAdmin());

        foreach (CatalogoPermisos::claves() as $permiso) {
            Gate::define($permiso, fn (Usuario $usuario): bool =>
                $usuario->activo && in_array($permiso, $usuario->rol?->permisos() ?? [], true)
            );
        }
    }
}
