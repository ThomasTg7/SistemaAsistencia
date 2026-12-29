<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * horas_extra pasa a indicar si hubo extra (1) o no (0). La hora de la marca sigue en extra_at.
 * Las que habían quedado en 0, "por revisar", se incluyen otra vez en el próximo envío diario.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $enCero = DB::table('jornadas')->whereNotNull('extra_at')->where('horas_extra', 0)->lockForUpdate()->pluck('id');
            foreach ($enCero as $id) {
                DB::table('jornadas')->where('id', $id)->update(['reporte_pendiente' => (string) Str::uuid()]);
            }
            DB::table('jornadas')->whereNotNull('extra_at')->update(['horas_extra' => 1]);
            DB::table('jornadas')->where('por_revisar', true)->update(['por_revisar' => false]);
        });
    }

    /** El cálculo anterior no se guarda aparte; extra_at conserva la hora marcada. */
    public function down(): void {}
};
