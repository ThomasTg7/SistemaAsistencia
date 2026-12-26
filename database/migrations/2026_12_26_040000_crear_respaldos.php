<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('respaldos', function (Blueprint $table) {
            $table->id();
            $table->string('origen', 12);
            $table->string('estado', 14)->index();
            $table->dateTime('inicio')->index();
            $table->dateTime('fin')->nullable();
            $table->string('archivo')->nullable()->unique();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->string('sha256', 64)->nullable();
            $table->string('disco_replica')->nullable();
            $table->string('motivo')->nullable();
            $table->dateTime('ensayado_en')->nullable();
            $table->unsignedInteger('ensayo_ms')->nullable();
        });

        Schema::create('respaldos_ajustes', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedSmallInteger('retencion');
            $table->dateTime('ensayado_en')->nullable();
            $table->unsignedInteger('ensayo_ms')->nullable();
        });

        DB::table('respaldos_ajustes')->insert(['id' => 1, 'retencion' => 7]);
    }

    public function down(): void
    {
        Schema::dropIfExists('respaldos_ajustes');
        Schema::dropIfExists('respaldos');
    }
};
