<?php

namespace App\Console\Commands;

use App\Models\Usuario;
use App\Support\AccesoCuenta;
use App\Support\Actividad;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecuperarUsuarioCommand extends Command
{
    protected $signature = 'usuario:recuperar {usuario : Usuario de Administración}';

    protected $description = 'Emite una clave temporal de recuperación para Administración y cierra las sesiones anteriores.';

    public function handle(): int
    {
        if (! $this->confirm('¿Generar una clave temporal y cerrar las sesiones de esta cuenta?')) {
            return self::FAILURE;
        }

        $clave = DB::transaction(function (): ?string {
            $cuenta = Usuario::whereKey($this->argument('usuario'))->lockForUpdate()->first();
            if (! $cuenta?->activo || ! $cuenta->isAdmin()) {
                return null;
            }

            $clave = AccesoCuenta::emitirTemporal($cuenta);
            $cuenta->save();
            Actividad::registrar('usuario.restablecer', $cuenta, ['origen' => 'consola']);

            return $clave;
        }, attempts: 3);

        if ($clave === null) {
            $this->error('Indica una cuenta de Administración activa.');

            return self::FAILURE;
        }

        $this->line('Clave temporal de un uso: '.$clave);

        return self::SUCCESS;
    }
}
