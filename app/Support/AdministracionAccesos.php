<?php

namespace App\Support;

use App\Models\Rol;
use App\Models\Usuario;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdministracionAccesos
{
    public static function nombre(): array
    {
        return ['required', 'string', 'max:100'];
    }

    public static function usuarioNuevo(): array
    {
        return ['required', 'string', 'max:50', Rule::unique('usuarios', 'usuario')];
    }

    public static function claveNueva(): array
    {
        return ['required', 'string', 'min:8', 'max:72', 'confirmed'];
    }

    public static function mensajes(): array
    {
        return [
            'usuario.unique' => 'El nombre de usuario ya está registrado.',
            'nombre.required' => 'Escribe un nombre.',
            'nombre.max' => 'El nombre admite hasta 100 caracteres.',
            'password.required' => 'Escribe una contraseña.',
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.',
            'password.max' => 'La contraseña supera el máximo admitido.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ];
    }

    public static function transaccion(Usuario $actor, Closure $operacion): mixed
    {
        return DB::transaction(function () use ($actor, $operacion) {
            // La fila protegida es el bloqueo común para cambios de cuentas y roles.
            $admin = Rol::where('clave', Rol::ADMIN)->lockForUpdate()->firstOrFail();
            $actorActual = Usuario::whereKey($actor->usuario)->lockForUpdate()->firstOrFail();
            abort_unless($actorActual->activo && $actorActual->rol_id === $admin->id, 403);

            return $operacion($admin);
        }, attempts: 3);
    }
}
