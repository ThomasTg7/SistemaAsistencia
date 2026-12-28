<?php

namespace App\Respaldos;

use App\Models\Respaldo;
use App\Support\Actividad;
use Carbon\CarbonImmutable;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class GestionRespaldos
{
    public const ZONA = 'America/Santiago';

    public const HORA = '03:00';

    private const ESPERA_PROGRAMADA = 60;

    public function __construct(
        private BaseRespaldo $base,
        private ArchivoRespaldo $archivo,
        private Filesystem $archivos,
    ) {}

    public function crear(bool $programado = false): Respaldo
    {
        $bloqueo = @fopen(config('respaldos.bloqueo'), 'c+b');
        $origen = $programado ? 'programado' : 'manual';
        if ($bloqueo === false) {
            $registro = Respaldo::create(['origen' => $origen, 'estado' => Respaldo::EN_CURSO, 'inicio' => now('UTC')]);

            return $this->fallar($registro, 'No se pudo abrir el bloqueo de respaldos.');
        }

        try {
            if (! flock($bloqueo, LOCK_EX | LOCK_NB)) {
                throw new FalloRespaldo('Ya se está creando un respaldo.');
            }

            $this->cerrarInterrumpidos();

            if ($programado && ($anterior = $this->programadoDeHoy())) {
                return $anterior;
            }

            $registro = Respaldo::create(['origen' => $origen, 'estado' => Respaldo::EN_CURSO, 'inicio' => now('UTC')]);

            return $this->guardar($registro);
        } finally {
            fclose($bloqueo);
        }
    }

    public function retencion(): int
    {
        return max(1, (int) (DB::table('respaldos_ajustes')->where('id', 1)->value('retencion') ?? 7));
    }

    public function cambiarRetencion(int $retencion): void
    {
        DB::transaction(function () use ($retencion) {
            $anterior = DB::table('respaldos_ajustes')->where('id', 1)->lockForUpdate()->value('retencion');
            if ((int) $anterior !== $retencion) {
                DB::table('respaldos_ajustes')->where('id', 1)->update(['retencion' => $retencion]);
                Actividad::registrar('respaldos.retencion', null, ['anterior' => (int) $anterior, 'copias' => $retencion]);
            }
        });
    }

    public function rutaLocal(Respaldo $respaldo): ?string
    {
        if (! is_string($respaldo->archivo)
            || ! preg_match('/\Aasistencia-[a-f0-9-]{36}\.zip\z/', $respaldo->archivo)) {
            return null;
        }
        $archivo = rtrim(config('respaldos.directorio'), '/\\').'/'.$respaldo->archivo;

        return ! is_link(dirname($archivo)) && ! is_link($archivo) ? $archivo : null;
    }

    public function abrir(Respaldo $respaldo)
    {
        $ruta = $this->rutaLocal($respaldo);
        $flujo = $ruta === null ? false : @fopen($ruta, 'rb');
        if ($flujo === false) {
            throw new FalloRespaldo('El archivo del respaldo no está disponible.');
        }
        $huella = hash_init('sha256');
        $bytes = hash_update_stream($huella, $flujo);
        if ($bytes !== (int) $respaldo->bytes || ! hash_equals($respaldo->sha256, hash_final($huella)) || ! rewind($flujo)) {
            fclose($flujo);
            throw new FalloRespaldo('El archivo disponible no coincide con la copia verificada.');
        }

        return $flujo;
    }

    public function estado(bool $verificarArchivos = false): array
    {
        $ahora = CarbonImmutable::now(self::ZONA);
        $hoy = $ahora->setTime(3, 0);
        $proxima = $ahora->lt($hoy) ? $hoy : $hoy->addDay();
        $vencimientoPrograma = $ahora->lt($hoy->addMinutes(self::ESPERA_PROGRAMADA)) ? $hoy->subDay() : $hoy;
        $ultima = Respaldo::where('estado', Respaldo::VERIFICADO)->latest('id')->first();
        $intento = Respaldo::latest('id')->first();
        $ensayo = DB::table('respaldos_ajustes')->where('id', 1)->whereNotNull('ensayado_en')->first(['ensayado_en', 'ensayo_ms']);
        if ($ensayo) {
            $ensayo->ensayado_en = CarbonImmutable::parse($ensayo->ensayado_en, 'UTC');
        }
        $alertas = [];

        if (! ArchivoRespaldo::claveDisponible()) {
            $alertas[] = 'Configura la clave de cifrado para activar los respaldos.';
        }
        if (! config('respaldos.disco_replica')) {
            $alertas[] = 'Falta configurar una réplica privada fuera del servidor.';
        } elseif ($ultima && config('respaldos.disco_replica') !== $ultima->disco_replica) {
            $alertas[] = 'La última copia se verificó antes de configurar el destino externo actual.';
        }
        if ($ultima === null || $ultima->fin->lt($ahora->subHours(26))) {
            $alertas[] = 'Falta una copia verificada de las últimas 26 horas.';
        } else {
            $ruta = $this->rutaLocal($ultima);
            if (! $ruta || ! is_file($ruta) || @filesize($ruta) !== (int) $ultima->bytes) {
                $alertas[] = 'El archivo de la última copia verificada falta o cambió de tamaño.';
            } elseif ($verificarArchivos) {
                try {
                    fclose($this->abrir($ultima));
                    $this->archivo->verificarClave($ruta);
                    if ($ultima->disco_replica) {
                        $this->verificarReplica($ultima);
                    }
                } catch (Throwable $e) {
                    $alertas[] = $e instanceof FalloRespaldo ? $e->getMessage() : 'No se pudo comprobar la disponibilidad de la copia.';
                }
            }
        }
        if ($intento?->estado === Respaldo::FALLIDO) {
            $alertas[] = 'El último intento falló. '.$intento->motivo;
        }
        if ($intento?->estado === Respaldo::EN_CURSO && $intento->inicio->lt($ahora->subHour())) {
            $alertas[] = 'El último intento sigue abierto después de una hora.';
        }
        if (! Respaldo::where('origen', 'programado')
            ->where('estado', Respaldo::VERIFICADO)->where('inicio', '>=', $vencimientoPrograma->utc())->exists()) {
            $alertas[] = 'Falta confirmar la última copia programada.';
        }

        return compact('ultima', 'ensayo', 'proxima', 'alertas');
    }

    private function guardar(Respaldo $registro): Respaldo
    {
        $raiz = rtrim(config('respaldos.directorio'), '/\\');
        $id = (string) Str::uuid();
        $temporal = "$raiz/.tmp-$id";
        $publicado = false;
        $replicaIntentada = false;

        try {
            $this->prepararDirectorio($raiz, $temporal);
            if (! ArchivoRespaldo::claveDisponible()) {
                throw new FalloRespaldo('Configura RESPALDOS_CLAVE para cifrar y comprobar las copias.');
            }
            $inventario = $this->base->copiar($temporal);
            $comprimido = $this->archivo->preparar($temporal, $inventario);
            $registro->update([
                'archivo' => "asistencia-$id.zip",
                'bytes' => filesize($comprimido),
                'sha256' => hash_file('sha256', $comprimido),
                'disco_replica' => config('respaldos.disco_replica'),
            ]);

            $destino = $this->rutaLocal($registro);
            if ($destino === null || ! @rename($comprimido, $destino)) {
                throw new FalloRespaldo('No se pudo publicar el archivo en el destino privado.');
            }
            $publicado = true;
            fclose($this->abrir($registro));

            if ($registro->disco_replica) {
                $replicaIntentada = true;
                $this->replicar($registro, $destino);
                $this->verificarReplica($registro);
            }

            DB::transaction(function () use ($registro) {
                $registro->update(['estado' => Respaldo::VERIFICADO, 'fin' => now('UTC')]);
                Actividad::registrar('respaldos.verificado', $registro, [
                    'origen' => $registro->origen, 'bytes' => $registro->bytes, 'replicado' => (bool) $registro->disco_replica,
                ]);
            });
        } catch (Throwable $e) {
            if ($publicado) {
                @unlink($destino);
            }
            if ($replicaIntentada) {
                $this->borrarReplicaFallida($registro);
            }
            $registro->fill(['archivo' => null, 'sha256' => null, 'disco_replica' => null]);
            Log::warning('No se completó un respaldo.', ['id' => $registro->id, 'tipo' => $e::class]);

            return $this->fallar($registro, $e instanceof FalloRespaldo ? $e->getMessage() : 'No se pudo completar la copia de datos o archivos.');
        } finally {
            if (is_dir($temporal) && ! is_link($temporal)) {
                $this->archivos->deleteDirectory($temporal);
            }
        }

        $this->aplicarRetencion($registro);

        return $registro;
    }

    private function cerrarInterrumpidos(): void
    {
        foreach (Respaldo::where('estado', Respaldo::EN_CURSO)->cursor() as $registro) {
            $ruta = $this->rutaLocal($registro);
            if ($ruta && is_file($ruta)) {
                @unlink($ruta);
            }
            if ($registro->archivo && $registro->disco_replica) {
                $this->borrarReplicaFallida($registro);
            }
            $registro->fill(['archivo' => null, 'sha256' => null, 'disco_replica' => null]);
            $this->fallar($registro, 'La ejecución anterior se interrumpió.');
        }
    }

    private function prepararDirectorio(string $raiz, string $temporal): void
    {
        $this->archivos->ensureDirectoryExists($raiz, 0700);
        $ruta = realpath($raiz);
        $publica = realpath(public_path());
        if (! $ruta || ! $publica || is_link($raiz) || $this->incluidaEn($ruta, $publica)) {
            throw new FalloRespaldo('El destino local debe ser un directorio privado.');
        }
        foreach (glob("$raiz/.tmp-*", GLOB_ONLYDIR) ?: [] as $viejo) {
            if (preg_match('/\A\.tmp-[a-f0-9-]{36}\z/', basename($viejo)) && ! is_link($viejo)) {
                $this->archivos->deleteDirectory($viejo);
            }
        }
        $libre = @disk_free_space($raiz);
        if ($libre === false || $libre <= (int) config('respaldos.espacio_minimo')) {
            throw new FalloRespaldo('No hay espacio suficiente en el destino local.');
        }
        if (! @mkdir($temporal, 0700) || ! @mkdir("$temporal/tablas", 0700)) {
            throw new FalloRespaldo('No se pudo preparar el espacio privado de trabajo.');
        }
    }

    private function replicar(Respaldo $registro, string $destino): void
    {
        $flujo = fopen($destino, 'rb');
        try {
            if (! $this->discoReplica($registro)->writeStream($registro->archivo, $flujo, ['visibility' => 'private'])) {
                throw new FalloRespaldo('No se pudo escribir una réplica en el destino externo.');
            }
        } catch (Throwable $e) {
            throw $e instanceof FalloRespaldo ? $e : new FalloRespaldo('No se pudo escribir una réplica en el destino externo.');
        } finally {
            fclose($flujo);
        }
    }

    private function verificarReplica(Respaldo $registro): void
    {
        try {
            $flujo = $this->discoReplica($registro)->readStream($registro->archivo);
        } catch (Throwable) {
            $flujo = null;
        }
        if (! is_resource($flujo)) {
            throw new FalloRespaldo('La réplica externa no está disponible para verificación.');
        }
        try {
            $huella = hash_init('sha256');
            $bytes = hash_update_stream($huella, $flujo);
            if ($bytes !== (int) $registro->bytes || ! hash_equals($registro->sha256, hash_final($huella))) {
                throw new FalloRespaldo('La réplica externa no coincide con el respaldo local.');
            }
        } finally {
            fclose($flujo);
        }
    }

    private function discoReplica(Respaldo $registro)
    {
        $nombre = $registro->disco_replica;
        $discos = config('filesystems.disks');
        $destino = $discos[$nombre] ?? null;
        if (! $destino || in_array($nombre, ['local', 'public'], true)
            || ($destino['visibility'] ?? 'private') !== 'private') {
            throw new FalloRespaldo('El destino de réplica debe ser un disco privado separado.');
        }
        if (($destino['driver'] ?? null) === 'local') {
            $ruta = realpath($destino['root']);
            $base = realpath(config('respaldos.directorio'));
            if (! $ruta || ! $base || $this->incluidaEn($ruta, $base) || $this->incluidaEn($base, $ruta)
                || $this->incluidaEn($ruta, realpath(public_path()))) {
                throw new FalloRespaldo('El destino local de réplica debe estar montado fuera de la carpeta de respaldos y de la web.');
            }
        }

        return Storage::disk($nombre);
    }

    private function incluidaEn(string $ruta, string $base): bool
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $ruta = strtolower($ruta);
            $base = strtolower($base);
        }

        return $ruta === $base || str_starts_with($ruta, rtrim($base, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR);
    }

    private function aplicarRetencion(Respaldo $vigente): void
    {
        try {
            fclose($this->abrir($vigente));
            $anteriores = Respaldo::where('estado', Respaldo::VERIFICADO)->latest('id')->get()->skip($this->retencion());
            foreach ($anteriores as $anterior) {
                if ($anterior->disco_replica && ! $this->discoReplica($anterior)->delete($anterior->archivo)) {
                    throw new FalloRespaldo('Quedó pendiente retirar una réplica antigua.');
                }
                $ruta = $this->rutaLocal($anterior);
                if ($ruta && is_file($ruta) && ! @unlink($ruta)) {
                    throw new FalloRespaldo('Quedó pendiente retirar un archivo antiguo.');
                }
                $anterior->update(['estado' => Respaldo::RETIRADO]);
            }
        } catch (Throwable) {
            $vigente->update(['motivo' => 'Hay copias antiguas pendientes de retirar.']);
        }
    }

    private function fallar(Respaldo $registro, string $motivo): Respaldo
    {
        DB::transaction(function () use ($registro, $motivo) {
            $registro->update(['estado' => Respaldo::FALLIDO, 'fin' => now('UTC'), 'motivo' => $motivo]);
            Actividad::registrar('respaldos.fallido', $registro, ['origen' => $registro->origen, 'motivo' => $motivo]);
        });

        return $registro;
    }

    private function borrarReplicaFallida(Respaldo $registro): void
    {
        try {
            $this->discoReplica($registro)->delete($registro->archivo);
        } catch (Throwable) {
            Log::warning('Quedó una réplica de respaldo pendiente de revisar.', ['id' => $registro->id]);
        }
    }

    private function programadoDeHoy(): ?Respaldo
    {
        return Respaldo::where('origen', 'programado')->where('estado', Respaldo::VERIFICADO)
            ->where('inicio', '>=', CarbonImmutable::today(self::ZONA)->utc())->latest('id')->first();
    }
}
