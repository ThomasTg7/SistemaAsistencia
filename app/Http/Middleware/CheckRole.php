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
        // Verifica si el usuario está autenticado
        if (!auth()->check()) {
            return redirect()->route('login')->with('error', 'Debes iniciar sesión para acceder.');
        }

        // Obtiene el usuario autenticado
        $user = auth()->user();

        // Verifica si el usuario tiene alguno de los roles permitidos
        foreach ($roles as $role) {
            if ($user->tipo_usuario === $role) {
                return $next($request);
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'No tienes permisos para esta acción.'], 403);
        }

        // Si no tiene ningún rol permitido, redirige con mensaje de error
        return redirect()->route('inicio')->with('error', 'No tienes permisos para acceder a esta sección.');
    }
}
