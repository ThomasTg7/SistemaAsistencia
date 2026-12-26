<?php

namespace App\Console\Commands;

use App\Models\Respaldo;
use App\Respaldos\FalloRespaldo;
use App\Respaldos\GestionRespaldos;
use Illuminate\Console\Command;

final class CrearRespaldo extends Command
{
    protected $signature = 'respaldos:crear {--programado : Registrar la ejecución diaria del planificador}';

    protected $description = 'Crea y comprueba una copia cifrada';

    public function handle(GestionRespaldos $respaldos): int
    {
        try {
            $respaldo = $respaldos->crear((bool) $this->option('programado'));
        } catch (FalloRespaldo $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if ($respaldo->estado !== Respaldo::VERIFICADO) {
            $this->error($respaldo->motivo);

            return self::FAILURE;
        }
        $this->info($respaldo->disco_replica ? 'Copia local y réplica verificadas.' : 'Copia local verificada.');

        return self::SUCCESS;
    }
}
