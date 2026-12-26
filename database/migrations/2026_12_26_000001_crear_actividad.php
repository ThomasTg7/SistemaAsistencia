<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('actividad', function (Blueprint $table) {
            $table->id();
            $table->dateTime('fecha')->index();
            $table->string('usuario', 50)->nullable()->index();
            $table->string('accion', 120)->index();
            $table->string('recurso')->nullable();
            $table->string('referencia')->nullable();
            $table->unsignedBigInteger('empresa_id')->nullable()->index();
            $table->json('datos');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('actividad');
    }
};
