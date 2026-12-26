<?php

namespace App\Models;

use App\Support\CatalogoPermisos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Rol extends Model
{
    protected $table = 'roles';

    public $timestamps = false;

    protected $fillable = ['nombre', 'descripcion'];

    protected $casts = ['de_sistema' => 'boolean'];

    public const ADMIN = 'admin';
    public const COORDINADOR = 'coordinador';

    private ?array $permisosEfectivos = null;

    protected static function booted(): void
    {
        static::creating(function (Rol $rol): void {
            $rol->clave ??= (string) Str::uuid();
        });
        static::saving(function (Rol $rol): void {
            $rol->nombre = Str::squish($rol->nombre);
            $rol->nombre_normalizado = Str::lower($rol->nombre);
        });
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class, 'rol_id');
    }

    public function esAdministracion(): bool
    {
        return $this->de_sistema && $this->clave === self::ADMIN;
    }

    public function permisos(): array
    {
        if ($this->esAdministracion()) {
            return CatalogoPermisos::claves();
        }

        return $this->permisosEfectivos ??= $this->resolverPermisos();
    }

    private function resolverPermisos(): array
    {
        $guardados = $this->permisosGuardados();
        return array_values(array_filter(CatalogoPermisos::claves(), fn (string $clave) =>
            in_array($clave, $guardados, true)
            && array_diff(CatalogoPermisos::REQUISITOS[$clave] ?? [], $guardados) === []
        ));
    }

    public function permisosGuardados(): array
    {
        return DB::table('rol_permisos')->where('rol_id', $this->id)->pluck('permiso')->all();
    }

    public function reemplazarPermisos(array $permisos): void
    {
        $this->permisosEfectivos = null;
        DB::table('rol_permisos')->where('rol_id', $this->id)->delete();
        DB::table('rol_permisos')->insert(array_map(fn (string $permiso) => [
            'rol_id' => $this->id, 'permiso' => $permiso,
        ], $permisos));
    }
}
