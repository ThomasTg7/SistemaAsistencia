<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $desconocidos = DB::table('usuarios')->pluck('tipo_usuario')
            ->uniqueStrict()->reject(fn ($tipo) => in_array($tipo, ['admin', 'coordinador'], true));

        if ($desconocidos->isNotEmpty()) {
            throw new RuntimeException('Tipos de usuario sin rol asignado: '.$desconocidos->toJson());
        }

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 80)->unique();
            $table->string('nombre', 80);
            $table->string('nombre_normalizado', 80)->unique();
            $table->string('descripcion', 500)->nullable();
            $table->boolean('de_sistema')->default(false);
        });

        Schema::create('rol_permisos', function (Blueprint $table) {
            $table->foreignId('rol_id')->constrained('roles')->cascadeOnDelete();
            $table->string('permiso', 80);
            $table->primary(['rol_id', 'permiso']);
        });

        $admin = DB::table('roles')->insertGetId([
            'clave' => 'admin', 'nombre' => 'Administración', 'nombre_normalizado' => 'administración',
            'descripcion' => 'Gestiona toda la instalación.', 'de_sistema' => true,
        ]);
        $coordinador = DB::table('roles')->insertGetId([
            'clave' => 'coordinador', 'nombre' => 'Coordinador', 'nombre_normalizado' => 'coordinador',
            'descripcion' => 'Coordina el marcaje y consulta los registros operativos.', 'de_sistema' => true,
        ]);

        DB::table('rol_permisos')->insert(array_map(fn ($permiso) => [
            'rol_id' => $coordinador, 'permiso' => $permiso,
        ], [
            'asistencia.marcar', 'asistencia.faltantes', 'personas.ver', 'personas.crear',
            'personas.credenciales', 'historial.ver', 'turnos.ver',
        ]));

        Schema::table('usuarios', function (Blueprint $table) {
            $table->foreignId('rol_id')->nullable();
            $table->boolean('todas_las_empresas')->default(true);
        });

        DB::table('usuarios')->where('tipo_usuario', 'admin')->update(['rol_id' => $admin]);
        DB::table('usuarios')->where('tipo_usuario', 'coordinador')->update(['rol_id' => $coordinador]);
        if (DB::table('usuarios')->whereNull('rol_id')->exists()) {
            throw new RuntimeException('Quedaron cuentas pendientes de asociar a un rol.');
        }

        Schema::table('usuarios', function (Blueprint $table) {
            $table->unsignedBigInteger('rol_id')->nullable(false)->change();
            $table->foreign('rol_id')->references('id')->on('roles')->restrictOnDelete();
        });

        Schema::create('empresa_usuario', function (Blueprint $table) {
            $table->foreignId('empresa_id')->constrained('empresas')->cascadeOnDelete();
            $table->string('usuario', 50);
            $table->foreign('usuario')->references('usuario')->on('usuarios')->cascadeOnDelete();
            $table->primary(['usuario', 'empresa_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('usuarios')->where('todas_las_empresas', false)->exists()
            || DB::table('usuarios')->join('roles', 'roles.id', '=', 'usuarios.rol_id')->where('de_sistema', false)->exists()) {
            throw new RuntimeException('La versión anterior no interpreta roles personalizados o alcances limitados asignados.');
        }

        Schema::dropIfExists('empresa_usuario');
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropForeign(['rol_id']);
        });
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn(['rol_id', 'todas_las_empresas']);
        });
        Schema::dropIfExists('rol_permisos');
        Schema::dropIfExists('roles');
    }
};
