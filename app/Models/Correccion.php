<?php

namespace App\Models;

use App\Casts\FechaHoraChile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Correccion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'correcciones';

    protected $fillable = ['jornada_id', 'campo', 'valor_anterior', 'valor_nuevo', 'motivo', 'usuario'];

    protected $casts = [
        'valor_anterior' => FechaHoraChile::class,
        'valor_nuevo' => FechaHoraChile::class,
    ];

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(Jornada::class);
    }
}
