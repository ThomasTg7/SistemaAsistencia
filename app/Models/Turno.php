<?php

namespace App\Models;

use App\Asistencia\HorarioJornada;
use App\Asistencia\VentanaTurno;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Turno extends Model
{
    protected $table = 'turnos';

    protected $fillable = [
        'empresa_id', 'nombre', 'hora_entrada', 'hora_salida', 'extras_hasta',
        'tolerancia_min', 'margen_extra_min', 'activo',
    ];

    protected $attributes = [
        'tolerancia_min' => 30,
        'margen_extra_min' => 10,
        'activo' => true,
    ];

    protected $casts = [
        'tolerancia_min' => 'integer',
        'margen_extra_min' => 'integer',
        'activo' => 'boolean',
    ];

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function trabajadores(): HasMany
    {
        return $this->hasMany(Trabajador::class);
    }

    public function horarioPara(string $fecha): HorarioJornada
    {
        return VentanaTurno::paraFecha(
            $this->hora_entrada,
            $this->hora_salida,
            $this->extras_hasta,
            $this->tolerancia_min,
            $this->margen_extra_min,
            $fecha,
        );
    }

    public function cruzaMedianoche(): bool
    {
        return substr($this->hora_salida, 0, 5) < substr($this->hora_entrada, 0, 5);
    }
}
