<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Postulacion extends Model
{
    protected $table = 'postulaciones';

    protected $fillable = [
        'cargo',
        'nombres',
        'apellidos',
        'rut',
        'fecha_nacimiento',
        'preferencia_turno',
        'ciudad_residencia',
        'direccion',
        'numero_contacto',
        'correo_electronico',
        'afp',
        'sistema_salud',
        'nacionalidad',
        'numero_calzado',
        'talla_ropa',
        'cv',
        'comentarios',
        'trabajo_con_nosotros',
    ];

    protected $casts = [
        'fecha_nacimiento' => 'date',
        'trabajo_con_nosotros' => 'boolean',
    ];

    // Accesor opcional: URL pública del CV si usas disk 'public'
    public function getCvUrlAttribute(): ?string
    {
        return $this->cv ? asset('storage/'.$this->cv) : null;
    }
}
