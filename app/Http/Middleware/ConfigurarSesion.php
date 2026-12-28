<?php

namespace App\Http\Middleware;

use App\Models\Ajustes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ConfigurarSesion
{
    public function handle(Request $request, Closure $next): Response
    {
        config(['session.lifetime' => (int) Ajustes::actual()->duracion_sesion]);

        return $next($request);
    }
}
