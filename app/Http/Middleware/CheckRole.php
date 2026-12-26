<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        $usuario = $request->user();
        if (! $usuario) {
            return redirect()->route('login')->with('error', 'Debes iniciar sesión para acceder.');
        }

        foreach ($roles as $role) {
            if (($role === 'admin' && $usuario->can('administrar'))
                || ($role === 'coordinador' && $usuario->isCoordinador())) {
                return $next($request);
            }
        }

        abort(403, 'No tienes permisos para esta acción.');
    }
}
