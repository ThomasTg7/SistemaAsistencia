<?php

namespace App\Models;

use App\Casts\Fecha;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PeriodoActividad extends Model
{
    protected $table = 'periodos_actividad';

    public $timestamps = false;

    protected $fillable = ['fecha_ingreso', 'fecha_retiro'];

    protected $casts = ['fecha_ingreso' => Fecha::class, 'fecha_retiro' => Fecha::class];

    /** El día del retiro admite regularizar una jornada ya transcurrida. */
    public function scopeIncluye(Builder $consulta, string $fecha): void
    {
        $consulta->where('fecha_ingreso', '<=', $fecha)
            ->where(fn (Builder $q) => $q->whereNull('fecha_retiro')->orWhere('fecha_retiro', '>=', $fecha));
    }
}
