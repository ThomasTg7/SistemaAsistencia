<?php

namespace App\Models;

use App\Casts\FechaHoraChile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ScheduledReportConfig extends Model
{
    protected $attributes = ['hora' => '06:00', 'activo' => false];

    protected $hidden = ['clave_zip', 'en_proceso'];

    protected $casts = [
        'activo' => 'boolean',
        'clave_zip' => 'encrypted',
        'en_proceso' => 'array',
        'ultimo_envio' => FechaHoraChile::class,
        'reintentar_at' => FechaHoraChile::class,
    ];

    public static function actual(): self
    {
        return self::find(1) ?? (new self)->forceFill(['id' => 1]);
    }

    public function confirmar(): void
    {
        DB::transaction(function () {
            // Una corrección concurrente ya tiene otro UUID y sigue pendiente.
            foreach (array_chunk($this->en_proceso['versiones'], 500) as $grupo) {
                DB::table('jornadas')->whereIn('reporte_pendiente', $grupo)->update(['reporte_pendiente' => null]);
            }
            $this->ultimo_envio = CarbonImmutable::parse($this->en_proceso['inicio']);
            $this->ultimo_dia = $this->ultimo_envio->toDateString();
            $this->cantidad = count($this->en_proceso['versiones']);
            $this->en_proceso = null;
            $this->limpiarError();
            $this->save();
        });
    }

    public function limpiarError(): void
    {
        $this->error = null;
        $this->intentos = 0;
        $this->reintentar_at = null;
    }
}
