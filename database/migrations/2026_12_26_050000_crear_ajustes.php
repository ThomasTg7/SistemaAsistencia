<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ajustes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80)->default('AGROPLUS');
            $table->string('logo')->nullable();
            $table->unsignedSmallInteger('duracion_sesion')->default(720);
            $table->boolean('recordarme')->default(true);
            $table->boolean('guia_completada')->default(false);
        });

        Schema::create('temporadas', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60)->unique();
            $table->date('desde');
            $table->date('hasta');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('temporadas');
        Schema::dropIfExists('ajustes');
    }
};
