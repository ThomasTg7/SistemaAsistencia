<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Respaldo extends Model
{
    public const EN_CURSO = 'en_curso';

    public const VERIFICADO = 'verificado';

    public const FALLIDO = 'fallido';

    public const RETIRADO = 'retirado';

    protected $table = 'respaldos';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['inicio' => 'immutable_datetime', 'fin' => 'immutable_datetime', 'ensayado_en' => 'immutable_datetime'];
    }
}
