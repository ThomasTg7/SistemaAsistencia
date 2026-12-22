<?php

namespace App\Models;

use App\Support\Rut;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Trabajador extends Model
{
    use HasFactory;

    protected $table = 'trabajadores';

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

    public function getNombreCompletoAttribute()
    {
        return "{$this->nombres} {$this->apellidos}";
    }

    public function getQrCodeUrlAttribute()
    {
        return asset($this->qr_code);
    }

    /** Con números busca por RUT en cualquier formato; sin números, por todas las palabras del nombre. */
    public function scopeBuscar(Builder $consulta, string $texto): void
    {
        if (preg_match('/\d/', $texto)) {
            $rut = preg_replace('/[^\dK]/', '', Rut::normalizar($texto));
            $consulta->whereRaw("REPLACE(rut, '-', '') LIKE ?", ["%$rut%"]);

            return;
        }

        foreach (preg_split('/[\s,]+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
            $consulta->where(fn (Builder $q) => $q
                ->where('nombres', 'like', "%$palabra%")->orWhere('apellidos', 'like', "%$palabra%"));
        }
    }
}
