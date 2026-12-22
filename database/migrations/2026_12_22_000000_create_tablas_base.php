<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuarios', function (Blueprint $table) {
            $table->string('usuario', 50)->primary();
            $table->string('nombre', 100);
            $table->string('password');
            $table->string('tipo_usuario', 20)->default('coordinador');
            $table->rememberToken();
        });

        Schema::create('empresas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('turnos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->string('nombre', 60);
            $table->time('hora_entrada');
            $table->time('hora_salida');
            $table->time('extras_hasta')->nullable();
            $table->unsignedSmallInteger('tolerancia_min')->default(30);
            $table->unsignedSmallInteger('margen_extra_min')->default(10);
            $table->boolean('activo')->default(true);
            $table->timestamps();
            $table->unique(['empresa_id', 'nombre']);
        });

        Schema::create('trabajadores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('turno_id')->nullable()->constrained('turnos');
            $table->string('nombres');
            $table->string('apellidos');
            $table->string('rut', 12)->unique();
            $table->date('fecha_ingreso');
            $table->string('qr_code')->nullable();
            $table->string('banco', 100)->nullable();
            $table->string('tipo_cuenta', 50)->nullable();
            $table->string('numero_cuenta', 50)->nullable();
            $table->string('numero_contacto', 20)->nullable();
            $table->string('domicilio')->nullable();
            $table->string('afp', 100)->nullable();
            $table->string('sistema_salud', 20)->nullable();
            $table->timestamp('fecha_creacion')->nullable();
            $table->timestamp('fecha_modificacion')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trabajadores');
        Schema::dropIfExists('turnos');
        Schema::dropIfExists('empresas');
        Schema::dropIfExists('usuarios');
    }
};
