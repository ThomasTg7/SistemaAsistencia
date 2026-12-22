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

    protected $attributes = ['is_active' => true];

    protected $casts = ['is_active' => 'boolean'];

    /**
     * Una empresa tiene MUCHOS turnos.
     */
    public function turnos()
    {
        return $this->hasMany(Turno::class, 'empresa_id');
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
