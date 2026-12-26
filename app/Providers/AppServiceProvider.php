<?php

namespace App\Providers;

use App\Models\Usuario;
use App\Support\CatalogoPermisos;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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

        RateLimiter::for('acceso-login', function (Request $request): array {
            $usuario = $request->input('usuario');
            $clave = is_string($usuario) ? Str::lower($usuario) : '';

            return [
                Limit::perMinute(30)->by($request->ip()),
                Limit::perMinute(5)->by($clave.'|'.$request->ip()),
            ];
        });
        RateLimiter::for('acceso-recuperacion', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));
        RateLimiter::for('acceso-correo', fn (Request $request) => Limit::perMinute(5)->by($request->user()?->usuario ?? $request->ip()));
    }
}
