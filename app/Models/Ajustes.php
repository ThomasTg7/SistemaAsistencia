<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Ajustes extends Model
{
    protected $table = 'ajustes';

    public $timestamps = false;

    public $incrementing = false;

    protected $fillable = ['nombre', 'logo', 'duracion_sesion', 'recordarme', 'guia_completada'];

    protected $attributes = ['id' => 1, 'nombre' => 'AGROPLUS', 'duracion_sesion' => 720, 'recordarme' => true, 'guia_completada' => false];

    protected $casts = ['recordarme' => 'boolean', 'guia_completada' => 'boolean'];

    public static function actual(): self
    {
        $peticion = request()->attributes;
        if (! $peticion->has('identidad')) {
            $actual = Schema::hasTable('ajustes') ? self::find(1) : null;
            $peticion->set('identidad', $actual ?? new self);
        }

        return $peticion->get('identidad');
    }

    public function urlLogo(): string
    {
        return $this->logo ? route('identidad.logo', ['v' => $this->logo]) : asset('img/logo.png');
    }
}
