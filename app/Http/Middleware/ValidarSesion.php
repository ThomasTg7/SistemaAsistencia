<?php

namespace App\Http\Middleware;

use App\Models\Ajustes;
use App\Support\AccesoCuenta;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ValidarSesion
{
    public function handle(Request $request, Closure $next): Response
    {
        $cuenta = $request->user();
        if (! $cuenta) {
            return $next($request);
        }

        $recordada = Auth::viaRemember();
        $version = $request->session()->get(AccesoCuenta::VERSION, 1);
        if (! $cuenta->activo
            || ($cuenta->requiere_cambio_clave && ! $cuenta->clave_temporal_vence_at?->isFuture())
            || ($recordada && (! Ajustes::actual()->recordarme || $cuenta->requiere_cambio_clave))
            || (! $recordada && $version !== $cuenta->version_sesion)) {
            AccesoCuenta::cerrar($request);

            return $next($request);
        }

        if ($recordada || ! $request->session()->has(AccesoCuenta::VERSION)) {
            $request->session()->put(AccesoCuenta::VERSION, $cuenta->version_sesion);
        }

        if ($cuenta->requiere_cambio_clave && ! $request->routeIs('cuenta', 'password.change', 'logout')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Cambia la clave temporal en Mi cuenta para continuar.'], 403);
            }

            return redirect()->route('cuenta');
        }

        return $next($request);
    }
}
