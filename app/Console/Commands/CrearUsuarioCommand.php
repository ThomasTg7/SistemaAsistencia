<?php

namespace App\Console\Commands;

use App\Models\Usuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CrearUsuarioCommand extends Command
{
    protected $signature = 'usuario:crear {usuario} {nombre} {--rol=admin : admin o coordinador}';

    protected $description = 'Crea un usuario de la plataforma. Pide la contraseña sin mostrarla.';

    public function handle(): int
    {
        $validador = Validator::make([
            'usuario' => $this->argument('usuario'),
            'nombre' => $this->argument('nombre'),
            'tipo_usuario' => $this->option('rol'),
            'password' => $this->secret('Contraseña (mínimo 8 caracteres)'),
            'password_confirmation' => $this->secret('Repite la contraseña'),
        ], [
            'usuario' => 'required|string|max:50|unique:usuarios,usuario',
            'nombre' => 'required|string|max:255',
            'tipo_usuario' => 'required|in:admin,coordinador',
            'password' => 'required|string|min:8|confirmed',
        ], ['tipo_usuario.in' => 'El rol debe ser admin o coordinador.']);

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $usuario = Usuario::create($validador->safe()->only(['usuario', 'nombre', 'tipo_usuario', 'password']));
        $this->info("Usuario {$usuario->usuario} creado.");

        return self::SUCCESS;
    }
}
