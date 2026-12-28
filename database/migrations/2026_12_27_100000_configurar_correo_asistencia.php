<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scheduled_report_configs', function (Blueprint $table) {
            $table->string('correo', 254)->nullable();
            $table->string('hora', 5)->default('06:00');
            $table->boolean('activo')->default(false);
            $table->text('clave_zip')->nullable();
            $table->date('ultimo_dia')->nullable();
            $table->dateTime('ultimo_envio')->nullable();
            $table->unsignedInteger('cantidad')->default(0);
            $table->longText('en_proceso')->nullable();
            $table->string('error')->nullable();
            $table->unsignedInteger('intentos')->default(0);
            $table->dateTime('reintentar_at')->nullable();
        });
        Schema::table('jornadas', function (Blueprint $table) {
            $table->uuid('reporte_pendiente')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('jornadas', function (Blueprint $table) {
            $table->dropIndex(['reporte_pendiente']);
            $table->dropColumn('reporte_pendiente');
        });
        Schema::table('scheduled_report_configs', function (Blueprint $table) {
            $table->dropColumn(['correo','hora','activo','clave_zip','ultimo_dia','ultimo_envio',
                'cantidad','en_proceso','error','intentos','reintentar_at']);
        });
    }
};
