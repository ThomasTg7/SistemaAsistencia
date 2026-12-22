<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Usuario extends Authenticatable
{
    use Notifiable;

    protected $table = 'usuarios';

    public $timestamps = false;

    // ✅ ESTAS 3 LÍNEAS SON CRÍTICAS
    protected $primaryKey = 'usuario';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'usuario',
        'password',
        'nombre',
        'tipo_usuario', // ✅ AGREGADO
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
    ];

    public function getAuthIdentifierName()
    {
        return 'usuario';
    }

    public function getAuthIdentifier()
    {
        return $this->usuario;
    }

    public function getAuthPassword()
    {
        return $this->password;
    }

    // ✅ NUEVOS MÉTODOS PARA VERIFICAR ROLES
    /**
     * Verifica si el usuario es administrador
     */
    public function isAdmin()
    {
        return $this->tipo_usuario === 'admin';
    }

    /**
     * Verifica si el usuario es coordinador
     */
    public function isCoordinador()
    {
        return $this->tipo_usuario === 'coordinador';
    }

    /**
     * Verifica si el usuario tiene un rol específico
     */
    public function hasRole($role)
    {
        return $this->tipo_usuario === $role;
    }
}
