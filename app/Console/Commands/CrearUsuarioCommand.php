<?php

namespace App\Console\Commands;

use App\Models\Usuario;
use App\Support\Actividad;
use App\Support\AdministracionAccesos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CrearUsuarioCommand extends Command
{
    protected $signature = 'usuario:crear {usuario} {nombre} {--rol=admin : admin o coordinador}';

    protected $description = 'Crea un usuario de la plataforma. Pide la contraseña sin mostrarla.';

    public function handle(): int
    {
        $validador = Validator::make([
            'usuario' => trim($this->argument('usuario')),
            'nombre' => trim($this->argument('nombre')),
            'tipo_usuario' => $this->option('rol'),
            'password' => $this->secret('Contraseña (mínimo 8 caracteres)'),
            'password_confirmation' => $this->secret('Repite la contraseña'),
        ], [
            'usuario' => AdministracionAccesos::usuarioNuevo(),
            'nombre' => AdministracionAccesos::nombre(),
            'tipo_usuario' => 'required|in:admin,coordinador',
            'password' => AdministracionAccesos::claveNueva(),
        ], AdministracionAccesos::mensajes() + ['tipo_usuario.in' => 'El rol debe ser admin o coordinador.']);

        if ($validador->fails()) {
            foreach ($validador->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $usuario = DB::transaction(function () use ($validador) {
            $usuario = Usuario::create($validador->safe()->only(['usuario', 'nombre', 'tipo_usuario', 'password']));
            Actividad::registrar('usuario.crear', $usuario, ['rol' => $usuario->rol->clave, 'origen' => 'consola']);

            return $usuario;
        });
        $this->info("Usuario {$usuario->usuario} creado.");

        return self::SUCCESS;
    }
}
