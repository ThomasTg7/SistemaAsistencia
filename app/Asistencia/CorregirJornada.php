<?php

namespace App\Asistencia;

use App\Models\Jornada;
use App\Models\Empresa;
use App\Models\Trabajador;
use App\Support\Actividad;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Corrige las horas de una jornada, recalcula y deja rastro. No toca las marcas originales. */
final class CorregirJornada
{
    /**
     * Los tres valores en null anulan la jornada.
     *
     * @throws MarcaRechazada
     */
    public function corregir(
        Jornada $jornada,
        ?CarbonImmutable $ingreso,
        ?CarbonImmutable $salida,
        ?CarbonImmutable $extra,
        string $motivo,
        string $usuario,
    ): Jornada {
        if (trim($motivo) === '') {
            throw new MarcaRechazada('Escribe un motivo.');
        }

        return DB::transaction(function () use ($jornada, $ingreso, $salida, $extra, $motivo, $usuario) {
            $persona = Trabajador::withoutGlobalScope('empresa')->lockForUpdate()->findOrFail($jornada->trabajador_id);
            $empresa = Empresa::lockForUpdate()->findOrFail($jornada->empresa_id);
            $jornada = Jornada::lockForUpdate()->findOrFail($jornada->id);
            if ($ingreso && ! $salida && (! $empresa->is_active || $persona->activo === false || $empresa->id !== $persona->empresa_id)) {
                throw new MarcaRechazada('No puedes dejar una jornada abierta sin una asignación activa en esta empresa.');
            }
            $this->validar($jornada, $ingreso, $salida, $extra);

            $cambios = [];
            foreach ([
                'ingreso_at' => [TipoMarca::Ingreso, $ingreso],
                'salida_at' => [TipoMarca::Salida, $salida],
                'extra_at' => [TipoMarca::Extra, $extra],
            ] as $columna => [$tipo, $nuevo]) {
                $anterior = $jornada->{$columna};
                // El formulario trabaja en minutos: no perder los segundos si no hubo cambio.
                if ($anterior?->format('Y-m-d H:i') === $nuevo?->setTimezone(VentanaTurno::ZONA)->format('Y-m-d H:i')) {
                    continue;
                }
                $jornada->{$columna} = $nuevo;
                $cambios[$columna] = [
                    'campo' => $tipo->value,
                    'valor_anterior' => $anterior,
                    'valor_nuevo' => $nuevo,
                    'motivo' => trim($motivo),
                    'usuario' => $usuario,
                ];
            }

            if ($cambios === []) {
                throw new MarcaRechazada('No hay cambios que guardar.');
            }

            if (isset($cambios['salida_at'])) {
                $jornada->salida_automatica = false;
            }
            $jornada->horas_extra = $extra === null ? 0 : CalculadoraExtras::horas($jornada->horario(), $extra);
            $jornada->por_revisar = $extra !== null && $jornada->horas_extra === 0;
            $jornada->save();
            $jornada->correcciones()->createMany(array_values($cambios));

            Actividad::registrar($ingreso ? 'Jornada corregida' : 'Jornada anulada', $jornada, ['campos' => array_keys($cambios)]);

            return $jornada;
        });
    }

    private function validar(Jornada $jornada, ?CarbonImmutable $ingreso, ?CarbonImmutable $salida, ?CarbonImmutable $extra): void
    {
        foreach (array_filter([$ingreso, $salida, $extra]) as $hora) {
            $jornada->exigirHoraCercana($hora);
        }
        if ($ingreso === null && ($salida !== null || $extra !== null)) {
            throw new MarcaRechazada('Falta el ingreso.');
        }
        if ($salida === null && $extra !== null) {
            throw new MarcaRechazada('Falta la salida.');
        }
        if ($salida !== null && $salida < $ingreso) {
            throw new MarcaRechazada('La salida no puede ser anterior al ingreso.');
        }
        if ($extra !== null && $jornada->extras_hasta === null) {
            throw new MarcaRechazada('Este turno no tiene horas extra.');
        }
    }
}
