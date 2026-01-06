<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RegistroAsistencia extends Model
{
    use HasFactory;

    protected $table = 'registro_asistencias';

    protected $fillable = [
        'rut',
        'fecha',
        'hora',
        'tipo'
    ];

    // Desactivar timestamps automáticos
    public $timestamps = false;

    // Definir casteos de tipos
    protected $casts = [
        'fecha' => 'date',
        'hora' => 'datetime:H:i:s'
    ];

    /**
     * Relación con el modelo Trabajador
     */
    public function trabajador()
    {
        return $this->belongsTo(Trabajador::class, 'rut', 'rut');
    }

    /**
     * Scope para filtrar por RUT
     */
    public function scopeByRut($query, $rut)
    {
        return $query->where('rut', $rut);
    }

    /**
     * Scope para filtrar por fecha
     */
    public function scopeByFecha($query, $fecha)
    {
        return $query->where('fecha', $fecha);
    }

    /**
     * Scope para filtrar por tipo de registro
     */
    public function scopeByTipo($query, $tipo)
    {
        return $query->where('tipo', $tipo);
    }

    /**
     * Verificar si existe un registro de un tipo específico para una fecha
     */
    public static function existeRegistro($rut, $fecha, $tipo)
    {
        return self::where('rut', $rut)
            ->where('fecha', $fecha)
            ->where('tipo', $tipo)
            ->exists();
    }

    /**
     * Obtener el último registro de asistencia de un trabajador
     */
    public static function ultimoRegistro($rut)
    {
        return self::where('rut', $rut)
            ->orderBy('fecha', 'desc')
            ->orderBy('hora', 'desc')
            ->first();
    }
}
