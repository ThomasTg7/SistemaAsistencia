<?php

namespace App\Models;

use App\Asistencia\OrigenMarca;
use App\Asistencia\TipoMarca;
use App\Casts\FechaHoraChile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Evento original de marcaje. Solo se agrega; las correcciones van aparte. */
class Marca extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'marcas';

    protected $fillable = ['jornada_id', 'trabajador_id', 'tipo', 'marcada_at', 'origen', 'usuario', 'operacion'];

    protected $casts = [
        'tipo' => TipoMarca::class,
        'origen' => OrigenMarca::class,
        'marcada_at' => FechaHoraChile::class,
    ];

    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class);
    }

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(Jornada::class);
    }
}
