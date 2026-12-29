<?php

namespace App\Asistencia;

use App\Models\Empresa;
use App\Models\Jornada;
use App\Models\Trabajador;
use App\Support\Rut;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Registra una marca: elige la jornada, valida ventana y orden, y guarda. */
final class RegistrarMarca
{
    /** Antes de este tiempo desde el ingreso, la salida se confirma. */
    private const MINUTOS_SALIDA_TEMPRANA = 30;

    /**
     * $fechaForzada indica la jornada en un registro manual fuera de ventana, y exige $motivo.
     *
     * @throws MarcaRechazada
     */
    public function registrar(
        string $rut,
        TipoMarca $tipo,
        CarbonImmutable $momento,
        OrigenMarca $origen,
        ?string $usuario = null,
        ?string $fechaForzada = null,
        ?string $motivo = null,
        ?string $operacion = null,
        bool $confirmarSalidaTemprana = false,
    ): ResultadoMarca {
        $momento = $momento->setTimezone(VentanaTurno::ZONA);

        return DB::transaction(function () use ($rut, $tipo, $momento, $origen, $usuario, $fechaForzada, $motivo, $operacion, $confirmarSalidaTemprana) {
            // El bloqueo pone en fila dos lecturas simultáneas de la misma persona.
            $rut = Rut::normalizar($rut);
            $trabajador = Trabajador::select(Trabajador::CAMPOS_OPERATIVOS)->where('rut', $rut)->lockForUpdate()->first()
                ?? throw new MarcaRechazada(Rut::valido($rut) ? 'Trabajador no encontrado.' : 'RUT no válido. Revisa el dígito verificador.');

            // Las bajas toman estos mismos bloqueos antes de consultar las jornadas.
            $empresa = Empresa::whereKey($trabajador->empresa_id)->sharedLock()->firstOrFail();
            $operativa = $trabajador->activo && $empresa->is_active;
            $manual = $origen === OrigenMarca::Manual;
            if (! $manual && ! $empresa->is_active) {
                throw new MarcaRechazada('La empresa está desactivada.');
            }
            if (! $manual && ! $trabajador->activo) {
                throw new MarcaRechazada('El trabajador está inactivo.');
            }

            $jornada = $fechaForzada === null
                ? $this->elegirJornada($trabajador, $tipo, $momento, $manual)
                : $this->jornadaForzada($trabajador, $momento, $fechaForzada, $motivo);

            if ($manual && $jornada->empresa_id !== $empresa->id) {
                Empresa::whereKey($jornada->empresa_id)->sharedLock()->firstOrFail();
                $operativa = false;
            }
            if (! $operativa && $tipo === TipoMarca::Ingreso
                && CarbonImmutable::now(VentanaTurno::ZONA)->startOfMinute() <= $jornada->cierra_at) {
                throw new MarcaRechazada('Solo puedes regularizar jornadas cuya ventana ya cerró.');
            }

            $salidaAutomatica = $this->aplicar($jornada, $tipo, $momento);
            if ($confirmarSalidaTemprana && $tipo === TipoMarca::Salida) {
                $this->confirmarSalidaTemprana($trabajador, $jornada);
            }

            if ($fechaForzada !== null) {
                $jornada->nota = trim($jornada->nota."\nRegistro manual: ".trim($motivo));
            }
            $jornada->save();

            if ($salidaAutomatica) {
                $this->guardarMarca($jornada, TipoMarca::Salida, $jornada->salida_at, OrigenMarca::Automatica, null);
            }
            $this->guardarMarca($jornada, $tipo, $momento, $origen, $usuario, $operacion);
            if ($origen === OrigenMarca::Manual) {
                \App\Support\Actividad::registrar('Marca extraordinaria', $jornada, ['tipo' => $tipo->value]);
            }
            $jornada->setRelation('trabajador', $trabajador);

            return new ResultadoMarca($jornada, $tipo, $salidaAutomatica, $this->mensaje($jornada, $tipo, $momento, $salidaAutomatica));
        }, 3);
    }

    private function elegirJornada(Trabajador $trabajador, TipoMarca $tipo, CarbonImmutable $momento, bool $manual): Jornada
    {
        $posibles = collect([$momento->subDay(), $momento])
            ->map(fn (CarbonImmutable $dia) => $this->jornadaDe($trabajador, $dia->toDateString(), $manual))
            // Un turno que empieza a medianoche abre su ventana el día anterior.
            ->push($this->jornadaAbiertaDe($trabajador, $momento->addDay()->toDateString(), $momento, $manual))
            ->filter()
            ->values();

        if ($posibles->isEmpty()) {
            $ingreso = $trabajador->periodosActividad()->whereNull('fecha_retiro')
                ->where('fecha_ingreso', '>', $momento->toDateString())->first()?->fecha_ingreso;

            throw new MarcaRechazada($ingreso
                ? "Su fecha de ingreso es {$ingreso->format('d/m/Y')}."
                : 'Trabajador sin turno asignado.');
        }

        $abiertas = $posibles->filter(fn (Jornada $j) => $j->horario()->ventana($tipo)?->contiene($momento) ?? false);

        if ($abiertas->isEmpty()) {
            $this->rechazarPorHorario($posibles->first(
                fn (Jornada $j) => $j->horario()->ventanaTotal()->contiene($momento),
                $posibles->last()
            ), $tipo);
        }

        // Con dos ventanas abiertas: Ingreso abre la más reciente; Salida y Extra cierran la más antigua.
        return $tipo === TipoMarca::Ingreso
            ? $abiertas->last(fn (Jornada $j) => $j->ingreso_at === null, $abiertas->last())
            : $abiertas->first(
                fn (Jornada $j) => $j->ingreso_at !== null && $this->horaDe($j, $tipo) === null,
                fn () => $abiertas->first(fn (Jornada $j) => $j->ingreso_at !== null, $abiertas->last())
            );
    }

    private function jornadaAbiertaDe(Trabajador $trabajador, string $fecha, CarbonImmutable $momento, bool $manual): ?Jornada
    {
        $jornada = $this->jornadaDe($trabajador, $fecha, $manual);

        return $jornada?->horario()->ventanaTotal()->contiene($momento) ? $jornada : null;
    }

    private function jornadaForzada(Trabajador $trabajador, CarbonImmutable $momento, string $fecha, ?string $motivo): Jornada
    {
        if (trim((string) $motivo) === '') {
            throw new MarcaRechazada('Escribe un motivo.');
        }

        $jornada = $this->jornadaDe($trabajador, $fecha, true)
            ?? throw new MarcaRechazada('El trabajador no tiene un turno y un período de actividad válidos para esa jornada.');
        $jornada->exigirHoraCercana($momento);

        return $jornada;
    }

    /** Jornada guardada de esa fecha o una nueva sin guardar; null si no hay turno. */
    private function jornadaDe(Trabajador $trabajador, string $fecha, bool $manual): ?Jornada
    {
        $existente = $trabajador->jornadas()->where('fecha', $fecha)->whereNotNull('ingreso_at')
            ->when(! $manual, fn ($q) => $q->where('empresa_id', $trabajador->empresa_id))
            ->orderBy('id')->first();
        if ($existente) {
            return $existente;
        }

        $periodos = $trabajador->periodosActividad()->incluye($fecha);
        if (! $manual) {
            $periodos->whereNull('fecha_retiro');
        }
        if (! $periodos->exists()) {
            return null;
        }

        $turno = TurnoVigente::para($trabajador, $fecha, historico: $manual);
        if ($turno === null) {
            return null;
        }

        // Una jornada anulada se reutiliza con el horario vigente.
        $jornada = $trabajador->jornadas()->where('fecha', $fecha)->where('turno_id', $turno->id)->first()
            ?? new Jornada(['trabajador_id' => $trabajador->id]);
        $jornada->aplicarHorario($turno, $fecha);

        return $jornada;
    }

    /** Valida el orden y escribe la hora. Devuelve true si completó la salida. */
    private function aplicar(Jornada $jornada, TipoMarca $tipo, CarbonImmutable $momento): bool
    {
        if ($tipo !== TipoMarca::Ingreso && $jornada->ingreso_at === null) {
            throw new MarcaRechazada('Falta marcar ingreso.');
        }

        switch ($tipo) {
            case TipoMarca::Ingreso:
                $this->rechazarRepetida($jornada->ingreso_at, 'ingreso');
                $jornada->ingreso_at = $momento;

                return false;

            case TipoMarca::Salida:
                // La salida que marca la persona vale más que la que completó el sistema.
                if (! $jornada->salida_automatica) {
                    $this->rechazarRepetida($jornada->salida_at, 'salida');
                }
                if ($momento < $jornada->ingreso_at) {
                    throw new MarcaRechazada('La salida no puede ser anterior al ingreso.');
                }
                $jornada->salida_at = $momento;
                $jornada->salida_automatica = false;

                return false;

            case TipoMarca::Extra:
                if ($jornada->extras_hasta === null) {
                    throw new MarcaRechazada('Este turno no tiene horas extra.');
                }
                $this->rechazarRepetida($jornada->extra_at, 'horas extra');
                $jornada->extra_at = $momento;
                $jornada->horas_extra = 1; // Solo indica que hubo extra; no cuenta horas.

                if ($jornada->salida_at !== null) {
                    return false;
                }
                $jornada->salida_at = $jornada->fin_programado->max($jornada->ingreso_at);
                $jornada->salida_automatica = true;

                return true;
        }
    }

    /** Una salida casi inmediata suele ser un error de botón y cerraría la jornada del día. */
    private function confirmarSalidaTemprana(Trabajador $trabajador, Jornada $jornada): void
    {
        $minutos = (int) $jornada->ingreso_at->startOfMinute()->diffInMinutes($jornada->salida_at->startOfMinute());
        if ($minutos >= self::MINUTOS_SALIDA_TEMPRANA) {
            return;
        }
        $hace = match ($minutos) {
            0 => 'menos de 1 minuto',
            1 => '1 minuto',
            default => "$minutos minutos",
        };

        throw new MarcaRechazada("Ingresó hace $hace. ¿Registrar salida?", porConfirmar: $trabajador->nombre_completo);
    }

    private function rechazarRepetida(?CarbonImmutable $anterior, string $nombre): void
    {
        if ($anterior !== null) {
            throw new MarcaRechazada("Ya marcó {$nombre} a las {$anterior->format('H:i')}.");
        }
    }

    private function rechazarPorHorario(Jornada $jornada, TipoMarca $tipo): never
    {
        $ventana = $jornada->horario()->ventana($tipo)
            ?? throw new MarcaRechazada('Este turno no tiene horas extra.');

        $nombre = match ($tipo) {
            TipoMarca::Ingreso => 'Ingreso permitido',
            TipoMarca::Salida => 'Salida permitida',
            TipoMarca::Extra => 'Extra permitida',
        };

        throw new MarcaRechazada(
            "Fuera de horario. {$nombre} de {$ventana->desde->format('H:i')} a {$ventana->hasta->format('H:i')}.",
            fueraDeVentana: true,
        );
    }

    private function horaDe(Jornada $jornada, TipoMarca $tipo): ?CarbonImmutable
    {
        return match ($tipo) {
            TipoMarca::Ingreso => $jornada->ingreso_at,
            TipoMarca::Salida => $jornada->salida_at,
            TipoMarca::Extra => $jornada->extra_at,
        };
    }

    private function guardarMarca(Jornada $jornada, TipoMarca $tipo, CarbonImmutable $hora, OrigenMarca $origen, ?string $usuario, ?string $operacion = null): void
    {
        $jornada->marcas()->create([
            'trabajador_id' => $jornada->trabajador_id,
            'tipo' => $tipo,
            'marcada_at' => $hora,
            'origen' => $origen,
            'usuario' => $usuario,
            'operacion' => $operacion,
        ]);
    }

    private function mensaje(Jornada $jornada, TipoMarca $tipo, CarbonImmutable $momento, bool $salidaAutomatica): string
    {
        if ($tipo !== TipoMarca::Extra) {
            $nombre = $tipo === TipoMarca::Ingreso ? 'Ingreso registrado' : 'Salida registrada';

            return "{$nombre} a las {$momento->format('H:i')}.";
        }

        return "Horas extra registradas a las {$momento->format('H:i')}."
            .($salidaAutomatica ? " Salida completada a las {$jornada->salida_at->format('H:i')}." : '');
    }
}
