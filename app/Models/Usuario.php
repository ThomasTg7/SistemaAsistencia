<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class Usuario extends Authenticatable
{
    use Notifiable;

    protected $table = 'usuarios';

    public $timestamps = false;

    protected $primaryKey = 'usuario';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $attributes = [
        'todas_las_empresas' => true,
        'activo' => true,
        'requiere_cambio_clave' => false,
        'version_sesion' => 1,
    ];

    protected $fillable = [
        'usuario',
        'password',
        'nombre',
        'tipo_usuario',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'email_pendiente_token',
    ];

    protected $casts = [
        'password' => 'hashed',
        'todas_las_empresas' => 'boolean',
        'activo' => 'boolean',
        'ultimo_ingreso_at' => 'datetime',
        'email_verified_at' => 'datetime',
        'requiere_cambio_clave' => 'boolean',
        'clave_temporal_vence_at' => 'datetime',
        'clave_temporal_usada_at' => 'datetime',
        'version_sesion' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Usuario $usuario): void {
            if ($usuario->rol_id === null) {
                $usuario->rol_id = Rol::where('clave', $usuario->tipo_usuario ?? Rol::COORDINADOR)
                    ->where('de_sistema', true)->firstOrFail()->id;
            }
        });
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }

    public function empresas(): BelongsToMany
    {
        return $this->belongsToMany(Empresa::class, 'empresa_usuario', 'usuario', 'empresa_id');
    }

    public function asignarRol(Rol $rol): void
    {
        $this->rol()->associate($rol);
        $this->tipo_usuario = $rol->esAdministracion() ? Rol::ADMIN : Rol::COORDINADOR;
    }

    public function isAdmin(): bool
    {
        return $this->rol?->esAdministracion() ?? false;
    }

    public function isCoordinador(): bool
    {
        return $this->rol?->clave === Rol::COORDINADOR;
    }

    /** @return list<int>|null */
    public function empresasPermitidas(): ?array
    {
        if ($this->isAdmin() || $this->todas_las_empresas) {
            return null;
        }

        return DB::table('empresa_usuario')->where('usuario', $this->usuario)
            ->orderBy('empresa_id')->pluck('empresa_id')->map(fn ($id) => (int) $id)->all();
    }

    public function empresaPermitida(int|string $id): bool
    {
        $empresas = $this->empresasPermitidas();

        return $empresas === null || in_array((int) $id, $empresas, true);
    }
}
