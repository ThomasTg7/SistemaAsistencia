<?php

namespace App\Respaldos;

use App\Asistencia\ReporteAsistencia;
use App\Models\Respaldo;
use App\Support\Actividad;
use Closure;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EnsayoRespaldo
{
    public function __construct(
        private BaseRespaldo $base,
        private ArchivoRespaldo $archivo,
        private Filesystem $archivos,
    ) {}

    public function ejecutar(
        string $archivo,
        bool $mysql = false,
        ?string $salida = null,
        ?Closure $comprobar = null,
    ): array {
        if (! is_file($archivo) || ! is_readable($archivo)) {
            throw new FalloRespaldo('Indica un archivo cifrado de respaldo que se pueda leer.');
        }
        $inicio = hrtime(true);
        $original = DB::getDefaultConnection();
        $correo = config('mail.default');
        $directorio = $this->crearDirectorio($salida);
        $nombre = 'ensayo_'.str_replace('-', '', (string) Str::uuid());
        $servidor = $nombre.'_servidor';
        $baseNueva = false;
        $terminado = false;
        $huellaArchivo = hash_file('sha256', $archivo);
        config(['mail.default' => 'array']);

        try {
            $inventario = $this->archivo->verificar($archivo, $directorio);
            if ($mysql) {
                $destino = $this->configurarMysql($servidor, $nombre);
                $baseNueva = true;
            } else {
                $destino = "$directorio/ensayo.sqlite";
                $this->crearSqlite($nombre, $destino);
            }

            if (Artisan::call('migrate', ['--database' => $nombre, '--force' => true]) !== 0) {
                throw new FalloRespaldo('No se pudo instalar el esquema en la base de ensayo.');
            }
            $this->base->restaurar(DB::connection($nombre), $directorio, $inventario);
            DB::setDefaultConnection($nombre);
            $this->comprobarExcel();
            if ($comprobar) {
                $comprobar($destino, $directorio, $inventario);
            }
            DB::setDefaultConnection($original);
            $duracion = (int) round((hrtime(true) - $inicio) / 1_000_000);
            $this->registrar($huellaArchivo, $duracion, $mysql);
            $this->archivos->deleteDirectory("$directorio/tablas");
            $terminado = true;

            return ['destino' => $salida === null ? null : $destino, 'duracion' => $duracion, 'tablas' => $inventario['tablas']];
        } finally {
            DB::setDefaultConnection($original);
            config(['mail.default' => $correo]);
            DB::purge($nombre);
            try {
                if ($baseNueva && (! $terminado || $salida === null)) {
                    DB::connection($servidor)->statement("DROP DATABASE `$nombre`");
                }
            } finally {
                DB::purge($servidor);
                if (! $terminado || $salida === null) {
                    $this->archivos->deleteDirectory($directorio);
                }
            }
        }
    }

    private function crearDirectorio(?string $salida): string
    {
        $directorio = $salida ?? sys_get_temp_dir().'/asistencia-'.Str::uuid();
        $padre = realpath(dirname($directorio));
        $carpeta = basename($directorio);
        $publica = realpath(public_path());
        if (! $padre || ! $publica || $carpeta === '..' || $carpeta === '.'
            || str_starts_with(strtolower($padre.DIRECTORY_SEPARATOR), strtolower($publica.DIRECTORY_SEPARATOR))
            || ! @mkdir($padre.DIRECTORY_SEPARATOR.$carpeta, 0700)) {
            throw new FalloRespaldo('Elige una carpeta nueva de ensayo dentro de un directorio privado existente.');
        }

        return $padre.DIRECTORY_SEPARATOR.$carpeta;
    }

    private function crearSqlite(string $nombre, string $destino): void
    {
        if (! touch($destino)) {
            throw new FalloRespaldo('No se pudo iniciar la base SQLite temporal.');
        }
        config(["database.connections.$nombre" => [
            'driver' => 'sqlite', 'database' => $destino, 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
    }

    private function configurarMysql(string $servidor, string $nombre): string
    {
        $url = config('respaldos.mysql_ensayo_url');
        if (! is_string($url) || $url === '') {
            throw new FalloRespaldo('Configura RESPALDOS_MYSQL_ENSAYO_URL con el servidor aislado de ensayo.');
        }
        $configuracion = (new ConfigurationUrlParser)->parseConfiguration(['url' => $url]);
        if (! in_array($configuracion['driver'] ?? null, ['mysql', 'mariadb'], true)
            || empty($configuracion['host']) || empty($configuracion['username'])) {
            throw new FalloRespaldo('Indica el servidor y usuario del MySQL o MariaDB aislado de ensayo.');
        }

        $configuracion = [
            'driver' => 'mysql', 'port' => 3306, 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '', 'strict' => true, ...$configuracion, 'database' => '',
        ];
        config([
            "database.connections.$servidor" => $configuracion,
            "database.connections.$nombre" => [...$configuracion, 'database' => $nombre],
        ]);
        DB::connection($servidor)->statement("CREATE DATABASE `$nombre` CHARACTER SET utf8mb4");

        return $nombre;
    }

    private function comprobarExcel(): void
    {
        $fecha = DB::table('jornadas')->max('fecha');
        $filtros = $fecha ? ['desde' => $fecha, 'hasta' => $fecha] : [];
        $libro = app(ReporteAsistencia::class)->excel($filtros);
        try {
            if ($libro->getSheetNames() !== ['Cuenta de asistencias', 'Registro Bruto', 'Hoja Optimizada']) {
                throw new FalloRespaldo('El Excel de comprobación no se pudo reconstruir.');
            }
        } finally {
            $libro->disconnectWorksheets();
        }
    }

    private function registrar(string $huella, int $duracion, bool $mysql): void
    {
        DB::transaction(function () use ($huella, $duracion, $mysql) {
            $respaldo = Respaldo::where('sha256', $huella)->latest('id')->first();
            $resultado = ['ensayado_en' => now('UTC'), 'ensayo_ms' => $duracion];
            $respaldo?->update($resultado);
            DB::table('respaldos_ajustes')->where('id', 1)->update($resultado);
            Actividad::registrar('respaldos.ensayado', $respaldo, ['duracion_ms' => $duracion, 'motor' => $mysql ? 'mysql' : 'sqlite']);
        });
    }
}
