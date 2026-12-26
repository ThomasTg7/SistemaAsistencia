<?php

namespace App\Console\Commands;

use App\Respaldos\GestionRespaldos;
use Illuminate\Console\Command;

final class EstadoRespaldos extends Command
{
    protected $signature = 'respaldos:estado {--verificar-archivos : Comprobar también la huella local y de la réplica}';

    protected $description = 'Comprueba el estado de los respaldos sin depender del planificador de Laravel';

    public function handle(GestionRespaldos $respaldos): int
    {
        $estado = $respaldos->estado((bool) $this->option('verificar-archivos'));
        foreach ($estado['alertas'] as $alerta) {
            $this->error($alerta);
        }

        if ($estado['alertas'] !== []) {
            return self::FAILURE;
        }
        $this->info('Copia vigente y última ejecución programada confirmada.');

        return self::SUCCESS;
    }
}
