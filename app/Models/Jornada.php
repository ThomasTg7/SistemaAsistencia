<?php

namespace App\Models;

use App\Asistencia\EstadoJornada;
use App\Asistencia\HorarioJornada;
use App\Asistencia\MarcaRechazada;
use App\Casts\Fecha;
use App\Casts\FechaHoraChile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Jornada extends Model
{
    protected $table = 'jornadas';

    protected $hidden = ['reporte_pendiente'];

    protected static function booted(): void
    {
        static::saving(function (self $jornada) {
            if ($jornada->isDirty(['ingreso_at', 'salida_at', 'extra_at'])) {
                $jornada->reporte_pendiente = (string) \Illuminate\Support\Str::uuid();
            }
        });
    }

    protected $fillable = ['trabajador_id'];

    protected $attributes = [
        'salida_automatica' => false,
        'horas_extra' => 0,
        'por_revisar' => false,
    ];

    protected $casts = [
        'fecha' => Fecha::class,
        'inicio_programado' => FechaHoraChile::class,
        'fin_programado' => FechaHoraChile::class,
        'extras_hasta' => FechaHoraChile::class,
        'cierra_at' => FechaHoraChile::class,
        'ingreso_at' => FechaHoraChile::class,
        'salida_at' => FechaHoraChile::class,
        'extra_at' => FechaHoraChile::class,
        'tolerancia_min' => 'integer',
        'margen_extra_min' => 'integer',
        'horas_extra' => 'integer',
        'salida_automatica' => 'boolean',
        'por_revisar' => 'boolean',
    ];

    public function trabajador(): BelongsTo
    {
        // La jornada pertenece a su empresa original aun después de un traslado.
        return $this->belongsTo(Trabajador::class)->withoutGlobalScope('empresa')
            ->select(['id', 'rut', 'nombres', 'apellidos']);
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function turno(): BelongsTo
    {
        return $this->belongsTo(Turno::class);
    }

    public function marcas(): HasMany
    {
        return $this->hasMany(Marca::class);
    }

    public function correcciones(): HasMany
    {
        return $this->hasMany(Correccion::class);
    }

    /** Copia el horario del turno para esa fecha. */
    public function aplicarHorario(Turno $turno, string $fecha): void
    {
        $horario = $turno->horarioPara($fecha);

        $this->turno_id = $turno->id;
        $this->empresa_id = $turno->empresa_id;
        $this->fecha = $fecha;
        $this->inicio_programado = $horario->inicio;
        $this->fin_programado = $horario->fin;
        $this->extras_hasta = $horario->extrasHasta;
        $this->tolerancia_min = $horario->toleranciaMin;
        $this->margen_extra_min = $horario->margenExtraMin;
        $this->cierra_at = $horario->ventanaTotal()->hasta;
    }

    /** Horario guardado en la jornada, no el actual del turno. */
    public function horario(): HorarioJornada
    {
        return new HorarioJornada(
            $this->inicio_programado,
            $this->fin_programado,
            $this->extras_hasta,
            $this->tolerancia_min,
            $this->margen_extra_min,
        );
    }

    /** Sin salida y con la ventana cerrada, o con una extra que alguien debe revisar. */
    public function scopePorResolver(Builder $consulta, CarbonImmutable $ahora): void
    {
        $consulta->whereNotNull('ingreso_at')->where(fn (Builder $q) => $q
            ->where('por_revisar', true)
            ->orWhere(fn (Builder $sin) => $sin->whereNull('salida_at')
                ->where('cierra_at', '<', $ahora->utc()->startOfMinute()->toDateTimeString())));
    }

    public function estado(CarbonImmutable $ahora): EstadoJornada
    {
        return match (true) {
            $this->por_revisar => EstadoJornada::PorRevisar,
            $this->salida_at !== null => EstadoJornada::Completa,
            $ahora->startOfMinute() <= $this->cierra_at => EstadoJornada::EnCurso,
            default => EstadoJornada::Incompleta,
        };
    }

    /** Evita asignar por error una hora de otro día: admite hasta 12 horas fuera del turno. */
    public function exigirHoraCercana(CarbonImmutable $hora): void
    {
        if ($hora < $this->inicio_programado->subHours(12) || $hora > $this->cierra_at->addHours(12)) {
            throw new MarcaRechazada('La hora no corresponde a esa jornada.');
        }
    }

    public function estaVacia(): bool
    {
        return $this->ingreso_at === null && $this->salida_at === null && $this->extra_at === null;
    }
}
