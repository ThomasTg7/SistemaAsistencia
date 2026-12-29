<?php

namespace App\Models;

use App\Asistencia\VentanaTurno;
use App\Casts\FechaHoraChile;
use App\Support\Actividad;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ScheduledReportConfig extends Model
{
    protected $attributes = ['hora' => '06:00', 'activo' => false];

    protected $hidden = ['clave_zip', 'en_proceso'];

    protected $casts = [
        'activo' => 'boolean',
        'en_proceso' => 'array',
        'ultimo_envio' => FechaHoraChile::class,
        'reintentar_at' => FechaHoraChile::class,
    ];

    public static function actual(): self
    {
        return self::find(1) ?? (new self)->forceFill(['id' => 1] + array_filter(['hora' => self::horaRecomendada()['hora'] ?? null]));
    }

    /**
     * Primera hora, en múltiplos de 5 minutos, en que ya cerraron todos los turnos del día anterior,
     * contando sus extras y su tolerancia. Null si no hay turnos activos.
     *
     * @return ?array{hora: string, turno: Turno}
     */
    public static function horaRecomendada(): ?array
    {
        $dia = CarbonImmutable::parse('2026-01-14', VentanaTurno::ZONA); // Sin cambio de hora.
        $cierre = fn (Turno $turno) => $turno->horarioPara($dia->toDateString())->ventanaTotal()->hasta;
        $ultimo = Turno::where('activo', true)->whereHas('empresa', fn ($q) => $q->where('is_active', true))
            ->orderBy('id')->get()->sortByDesc(fn (Turno $turno) => $cierre($turno)->getTimestamp())->first();
        if ($ultimo === null) {
            return null;
        }
        // El reporte es de días terminados: nunca sale antes de medianoche.
        $hora = $cierre($ultimo)->max($dia->addDay());

        return ['hora' => $hora->addMinutes(5 - $hora->minute % 5)->format('H:i'), 'turno' => $ultimo];
    }

    /** Cambia el destino del envío diario. Devuelve false si hay un envío en curso o sin confirmar. */
    public static function usarCorreo(string $correo, bool $activar = false, ?string $hora = null): bool
    {
        return (bool) Cache::lock('correo-asistencia', 900)->get(fn () => DB::transaction(function () use ($correo, $activar, $hora) {
            $config = self::actual();
            if ($config->en_proceso) {
                return false;
            }
            $config->correo = $correo;
            $config->activo = $config->activo || $activar;
            $config->hora = $hora ?? $config->hora;
            $config->limpiarError();
            $config->save();
            Actividad::registrar('asistencia.configurar_correo', $config, ['activo' => $config->activo, 'hora' => $config->hora]);

            return true;
        }));
    }

    public function confirmar(): void
    {
        DB::transaction(function () {
            // Una corrección concurrente ya tiene otro UUID y sigue pendiente.
            foreach (array_chunk($this->en_proceso['versiones'], 500) as $grupo) {
                DB::table('jornadas')->whereIn('reporte_pendiente', $grupo)->update(['reporte_pendiente' => null]);
            }
            $this->ultimo_envio = CarbonImmutable::parse($this->en_proceso['inicio']);
            $this->ultimo_dia = $this->ultimo_envio->toDateString();
            $this->cantidad = count($this->en_proceso['versiones']);
            $this->en_proceso = null;
            $this->limpiarError();
            $this->save();
        });
    }

    public function limpiarError(): void
    {
        $this->error = null;
        $this->intentos = 0;
        $this->reintentar_at = null;
    }
}
