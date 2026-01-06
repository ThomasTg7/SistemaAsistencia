<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ConfiguracionTurno extends Model
{
    use HasFactory;

    protected $table = 'configuracion_turnos';

    /**
     * The attributes that are mass assignable.
     * ✅ AÑADIDO: 'empresa_id' para poder asignarlo masivamente.
     */
    protected $fillable = [
        'empresa_id',
        'nombre_turno',
        'inicio_turno',
        'fin_turno',
        'inicio_horas_extras',
        'fin_horas_extras'
    ];

    public $timestamps = false;

    /**
     * The attributes that should be cast.
     * ✅ CORREGIDO: Nombres de columna actualizados con guion bajo.
     */
    protected $casts = [
        'inicio_turno' => 'datetime:H:i:s',
        'fin_turno' => 'datetime:H:i:s',
        'inicio_horas_extras' => 'datetime:H:i:s',
        'fin_horas_extras' => 'datetime:H:i:s'
    ];

    /**
     * Get the company that owns the shift configuration.
     * ✅ AÑADIDO: Una configuración de turno PERTENECE A una empresa.
     */
    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'empresa_id');
    }
}
