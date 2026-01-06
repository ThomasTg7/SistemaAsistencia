<?php

namespace App\Models;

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
        'nombres',
        'apellidos',
        'rut',
        'fecha_ingreso',
        'turno',
        'qr_code',
        'iv',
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
        'fecha_modificacion'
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

    public function getNombreCompletoAttribute()
    {
        return "{$this->nombres} {$this->apellidos}";
    }

    public function getQrCodeUrlAttribute()
    {
        return asset($this->qr_code);
    }
}
