<?php

namespace App\Models;

use App\Casts\Fecha;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Turno distinto al habitual para un trabajador en una fecha. */
class CambioTurno extends Model
{
    protected $table = 'cambios_turno';

    protected $fillable = ['trabajador_id', 'turno_id', 'fecha'];

    protected $casts = ['fecha' => Fecha::class];

    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class);
    }

    public function turno(): BelongsTo
    {
        return $this->belongsTo(Turno::class);
    }
}
