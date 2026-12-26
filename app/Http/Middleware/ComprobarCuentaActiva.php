<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ComprobarCuentaActiva
{
    public function handle(Request $request, Closure $next): Response
    {
        $cuenta = $request->user();
        if ($cuenta && ! $cuenta->activo) {
            Auth::logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $next($request);
    }
}
