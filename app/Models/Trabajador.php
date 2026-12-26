<?php

namespace App\Models;

use App\Support\Rut;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Trabajador extends Model
{
    use HasFactory;

    protected $table = 'trabajadores';

    protected $attributes = ['activo' => true];

    protected $casts = ['activo' => 'boolean'];

    public const CAMPOS_OPERATIVOS = ['id', 'empresa_id', 'turno_id', 'nombres', 'apellidos', 'rut', 'fecha_ingreso', 'activo'];

    public const CAMPOS_PRIVADOS = ['banco', 'tipo_cuenta', 'numero_cuenta', 'numero_contacto', 'domicilio', 'afp', 'sistema_salud'];

    protected $hidden = [...self::CAMPOS_PRIVADOS, 'qr_code'];

    protected static function booted(): void
    {
        static::created(function (Trabajador $trabajador): void {
            $trabajador->periodosActividad()->create(['fecha_ingreso' => $trabajador->fecha_ingreso]);
        });
    }

    /**
     * The attributes that are mass assignable.
     * ✅ CAMBIO: Añadidos todos los nuevos campos para permitir la asignación masiva.
     */
    protected $fillable = [
        'empresa_id',
        'turno_id',
        'nombres',
        'apellidos',
        'rut',
        'fecha_ingreso',
        'qr_code',
        'banco',
        'tipo_cuenta',
        'numero_cuenta',
        'numero_contacto',
        'domicilio',
        'afp',
        'sistema_salud',
    ];

    protected $dates = [
        'fecha_ingreso',
        'fecha_creacion',
        'fecha_modificacion',
    ];

    const CREATED_AT = 'fecha_creacion';

    const UPDATED_AT = 'fecha_modificacion';

    /**
     * Get the company that the employee belongs to.
     * Un trabajador PERTENECE A una empresa.
     */
    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }

    /** Turno que cumple normalmente; un CambioTurno puede reemplazarlo en una fecha. */
    public function turnoHabitual()
    {
        return $this->belongsTo(Turno::class, 'turno_id');
    }

    public function jornadas()
    {
        return $this->hasMany(Jornada::class);
    }

    public function cambiosTurno()
    {
        return $this->hasMany(CambioTurno::class);
    }

    public function periodosActividad(): HasMany
    {
        return $this->hasMany(PeriodoActividad::class);
    }

    public function scopeActivos(Builder $consulta): void
    {
        $consulta->where($consulta->qualifyColumn('activo'), true);
    }


    public function getNombreCompletoAttribute()
    {
        return "{$this->nombres} {$this->apellidos}";
    }

    /** Con números busca por RUT en cualquier formato; sin números, por todas las palabras del nombre. */
    public function scopeBuscar(Builder $consulta, string $texto): void
    {
        if (preg_match('/\d/', $texto)) {
            $rut = preg_replace('/[^\dK]/', '', Rut::normalizar($texto));
            $consulta->whereRaw("REPLACE(rut, '-', '') LIKE ?", ["%$rut%"]);

            return;
        }

        // Se compara aquí para ignorar tildes igual en cualquier base de datos.
        $palabras = preg_split('/[\s,]+/', self::sinTildes($texto), -1, PREG_SPLIT_NO_EMPTY);
        $ids = (clone $consulta)->toBase()->get(['id', 'nombres', 'apellidos'])
            ->filter(fn ($t) => Str::containsAll(self::sinTildes("$t->nombres $t->apellidos"), $palabras))
            ->pluck('id');
        $consulta->whereIntegerInRaw($consulta->qualifyColumn('id'), $ids);
    }

    private static function sinTildes(string $texto): string
    {
        return Str::lower(Str::ascii($texto));
    }
}
