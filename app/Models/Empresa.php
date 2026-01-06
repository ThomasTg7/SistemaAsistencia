<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Empresa extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'empresas';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = ['nombre'];

    /**
     * Get the shift configurations for the company.
     * Una empresa tiene MUCHAS configuraciones de turno.
     */
    public function turnos()
    {
        return $this->hasMany(ConfiguracionTurno::class, 'empresa_id');
    }

    /**
     * Get the employees for the company.
     * Una empresa tiene MUCHOS trabajadores.
     */
    public function trabajadores()
    {
        return $this->hasMany(Trabajador::class, 'empresa_id');
    }
}
