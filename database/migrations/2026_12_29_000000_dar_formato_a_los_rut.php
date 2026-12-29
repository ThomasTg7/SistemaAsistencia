<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Guarda los RUT como 12.345.678-5. Los textos que no son un RUT quedan igual. */
return new class extends Migration
{
    public function up(): void
    {
        $this->convertir(fn (string $rut) => preg_replace(
            '/^0*([1-9]\d?)(\d{3})(\d{3})-?([\dK])$/', '$1.$2.$3-$4', strtoupper(preg_replace('/[.\s]/', '', $rut))));
    }

    public function down(): void
    {
        $this->convertir(fn (string $rut) => preg_replace('/^(\d{1,2})\.(\d{3})\.(\d{3})-([\dK])$/', '$1$2$3-$4', $rut));
    }

    private function convertir(Closure $formato): void
    {
        DB::transaction(function () use ($formato) {
            $actuales = DB::table('trabajadores')->lockForUpdate()->pluck('rut', 'id');
            $nuevos = $actuales->map($formato);
            // Se comprueba antes de escribir para no dejar la tabla a medias ni unir fichas por error.
            if ($repetidos = $nuevos->duplicates()->unique()->implode(', ')) {
                throw new RuntimeException("Hay más de una ficha con el mismo RUT: $repetidos. Corrígelas y vuelve a migrar. No se cambió ningún RUT.");
            }
            foreach ($nuevos->diffAssoc($actuales) as $id => $rut) {
                DB::table('trabajadores')->where('id', $id)->update(['rut' => $rut]);
            }
        });
    }
};
