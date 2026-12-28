<?php

namespace App\Console\Commands;

use App\Respaldos\EnsayoRespaldo;
use App\Respaldos\FalloRespaldo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

final class EnsayarRespaldo extends Command
{
    protected $signature = 'respaldos:ensayar
        {archivo : Ruta del ZIP de respaldo}
        {--mysql : Crear una base temporal en el servidor de ensayo configurado}
        {--salida= : Conservar el resultado en una carpeta privada nueva}';

    protected $description = 'Restaura una copia en un espacio aislado y comprueba recuentos e integridad';

    public function handle(EnsayoRespaldo $ensayo): int
    {
        try {
            $resultado = $ensayo->ejecutar($this->argument('archivo'), (bool) $this->option('mysql'), $this->option('salida'));
        } catch (Throwable $e) {
            Log::warning('No se completó el ensayo de respaldo.', ['tipo' => $e::class]);
            $this->error($e instanceof FalloRespaldo ? $e->getMessage() : 'Falló la restauración aislada. Revisa el esquema y los permisos del destino.');

            return self::FAILURE;
        }

        $this->info(sprintf('Ensayo completado en %d ms.', $resultado['duracion']));
        $this->table(['Tabla', 'Filas'], collect($resultado['tablas'])->map(fn ($filas, $tabla) => [$tabla, $filas])->values());
        if ($resultado['destino'] !== null) {
            $this->line('Destino del ensayo '.$resultado['destino']);
        }

        return self::SUCCESS;
    }
}
