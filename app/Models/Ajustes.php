<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Ajustes extends Model
{
    /** Nombre de la organización, siempre completo. Los correos lo usan aunque se edite el de la plataforma. */
    public const NOMBRE = 'AGROPLUS RM';

    protected $table = 'ajustes';

    public $timestamps = false;

    public $incrementing = false;

    protected $fillable = ['nombre', 'logo', 'duracion_sesion', 'recordarme', 'guia_completada'];

    protected $attributes = ['id' => 1, 'nombre' => self::NOMBRE, 'duracion_sesion' => 720, 'recordarme' => true, 'guia_completada' => false];

    protected $casts = ['recordarme' => 'boolean', 'guia_completada' => 'boolean'];

    /** «AGROPLUS», «Agroplus» o «AGROPLUS R.M» pasan a ser el nombre completo, también si ya estaban guardados. */
    protected function nombre(): Attribute
    {
        $completo = fn (?string $nombre) => preg_match('/^\s*agroplus(\s*r\.?\s*m\.?)?\s*$/i', (string) $nombre) ? self::NOMBRE : $nombre;

        return Attribute::make(get: $completo, set: $completo);
    }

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
