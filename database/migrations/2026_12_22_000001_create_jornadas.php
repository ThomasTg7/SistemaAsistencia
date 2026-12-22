<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cambios_turno', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trabajador_id')->constrained('trabajadores')->cascadeOnDelete();
            $table->foreignId('turno_id')->constrained('turnos');
            $table->date('fecha');
            $table->timestamps();
            $table->unique(['trabajador_id', 'fecha']);
        });

        // Todas las columnas dateTime se guardan en UTC (cast FechaHoraChile).
        Schema::create('jornadas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trabajador_id')->constrained('trabajadores')->cascadeOnDelete();
            $table->foreignId('empresa_id')->constrained('empresas');
            $table->foreignId('turno_id')->constrained('turnos');
            $table->date('fecha');

            // Copia del horario: editar el turno no altera jornadas existentes.
            $table->dateTime('inicio_programado');
            $table->dateTime('fin_programado');
            $table->dateTime('extras_hasta')->nullable();
            $table->unsignedSmallInteger('tolerancia_min');
            $table->unsignedSmallInteger('margen_extra_min');
            $table->dateTime('cierra_at');

            $table->dateTime('ingreso_at')->nullable();
            $table->dateTime('salida_at')->nullable();
            $table->boolean('salida_automatica')->default(false);
            $table->dateTime('extra_at')->nullable();
            $table->unsignedTinyInteger('horas_extra')->default(0);

            $table->boolean('por_revisar')->default(false);
            $table->text('nota')->nullable();
            $table->timestamps();

            $table->unique(['trabajador_id', 'fecha', 'turno_id']);
            $table->index(['empresa_id', 'fecha']);
        });

        Schema::create('marcas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jornada_id')->constrained('jornadas')->cascadeOnDelete();
            $table->foreignId('trabajador_id')->constrained('trabajadores')->cascadeOnDelete();
            $table->string('tipo', 20);
            $table->dateTime('marcada_at');
            $table->string('origen', 20);
            $table->string('usuario', 50)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('correcciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jornada_id')->constrained('jornadas')->cascadeOnDelete();
            $table->string('campo', 20);
            $table->dateTime('valor_anterior')->nullable();
            $table->dateTime('valor_nuevo')->nullable();
            $table->string('motivo', 500);
            $table->string('usuario', 50);
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('correcciones');
        Schema::dropIfExists('marcas');
        Schema::dropIfExists('jornadas');
        Schema::dropIfExists('cambios_turno');
    }
};
