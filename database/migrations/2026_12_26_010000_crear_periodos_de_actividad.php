<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trabajadores', function (Blueprint $table) {
            $table->boolean('activo')->default(true);
        });

        Schema::create('periodos_actividad', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trabajador_id')->constrained('trabajadores');
            $table->date('fecha_ingreso');
            $table->date('fecha_retiro')->nullable();
            $table->index(['trabajador_id', 'fecha_retiro']);
        });

        DB::table('periodos_actividad')->insertUsing(
            ['trabajador_id', 'fecha_ingreso'],
            DB::table('trabajadores')->select('id', 'fecha_ingreso'),
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('periodos_actividad');

        Schema::table('trabajadores', function (Blueprint $table) {
            $table->dropColumn('activo');
        });
    }
};
