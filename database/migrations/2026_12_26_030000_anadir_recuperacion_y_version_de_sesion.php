<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->string('email', 254)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('email_pendiente', 254)->nullable();
            $table->string('email_pendiente_token', 64)->nullable();
            $table->boolean('requiere_cambio_clave')->default(false);
            $table->timestamp('clave_temporal_vence_at')->nullable();
            $table->timestamp('clave_temporal_usada_at')->nullable();
            $table->unsignedBigInteger('version_sesion')->default(1);
        });

        Schema::table('sessions', function (Blueprint $table) {
            $table->string('user_id', 50)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('usuarios')->where('version_sesion', '>', 1)->orWhereNotNull('email')->orWhereNotNull('email_pendiente')->exists()) {
            throw new RuntimeException('La versión anterior no interpreta revocaciones, contraseñas temporales o canales de recuperación.');
        }

        DB::table('sessions')->delete();
        Schema::table('sessions', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropUnique(['email']);
        });
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn([
                'email', 'email_verified_at', 'email_pendiente', 'email_pendiente_token',
                'requiere_cambio_clave', 'clave_temporal_vence_at', 'clave_temporal_usada_at', 'version_sesion',
            ]);
        });
    }
};
