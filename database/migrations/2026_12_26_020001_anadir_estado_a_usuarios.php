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
            $table->boolean('activo')->default(true);
            $table->timestamp('ultimo_ingreso_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('usuarios')->where('activo', false)->exists()) {
            throw new RuntimeException('La versión anterior no interpreta cuentas desactivadas.');
        }

        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn(['activo', 'ultimo_ingreso_at']);
        });
    }
};
