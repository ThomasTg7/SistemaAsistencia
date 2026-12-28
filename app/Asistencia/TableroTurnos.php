<?php

namespace App\Asistencia;

use App\Models\Jornada;
use App\Models\Trabajador;
use App\Models\Turno;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Quién está trabajando, quién falta y quién ya salió, en un momento dado. */
final class TableroTurnos
{
    /** @var Collection<int, object{turno: Turno, fecha: string, horario: HorarioJornada, empezo: bool, adentro: Collection<int, Jornada>, faltan: Collection<int, Trabajador>}> */
    public readonly Collection $turnos;

    /** @var Collection<int, Jornada> */
    private readonly Collection $jornadas;

    private readonly CarbonImmutable $ahora;

    public function __construct(CarbonImmutable $ahora)
    {
        $this->ahora = $ahora->setTimezone(VentanaTurno::ZONA);
        // Un turno dura menos de 24 horas: toda jornada abierta empezó ayer o después.
        $this->jornadas = Jornada::with('trabajador:id,nombres,apellidos,rut')->whereNotNull('ingreso_at')
            ->whereHas('trabajador', fn ($q) => $q->activos()->whereRelation('empresa', 'is_active', true))
            ->where('fecha', '>=', $this->ahora->subDay()->toDateString())->orderBy('ingreso_at')->get();
        $this->turnos = Turno::with('empresa')->where('activo', true)->whereRelation('empresa', 'is_active', true)
            ->orderBy('hora_entrada')->orderBy('id')->get()
            ->map(fn (Turno $turno) => $this->fila($turno))->filter()->values();
    }

    /** Personas trabajando ahora. */
    public function adentro(): int
    {
        return $this->turnos->sum(fn (object $fila) => $fila->adentro->count());
    }

    /** @return array<int, array{string, string}> Por id de trabajador: estado y texto. Sin entrada si no tiene turno ahora. */
    public function personas(): array
    {
        $estados = [];
        foreach ($this->jornadas as $jornada) {
            $salida = $jornada->extra_at ?? $jornada->salida_at;
            if ($jornada->salida_at !== null && $salida->isSameDay($this->ahora)) {
                $estados[$jornada->trabajador_id] = ['salio', "Salió {$salida->format('H:i')}"];
            }
        }
        foreach ($this->turnos as $fila) {
            foreach ($fila->faltan as $persona) {
                $estados[$persona->id] = ['falta', $fila->empezo ? 'Sin ingreso' : 'Por llegar'];
            }
        }
        foreach ($this->turnos as $fila) {
            foreach ($fila->adentro as $jornada) {
                $estados[$jornada->trabajador_id] = ['adentro', "Desde {$jornada->ingreso_at->format('H:i')}"];
            }
        }

        return $estados;
    }

    private function fila(Turno $turno): ?object
    {
        $fecha = TurnoVigente::fecha($turno, $this->ahora);
        $horario = $turno->horarioPara($fecha);
        $abierto = $horario->ventanaTotal()->contiene($this->ahora);
        $adentro = $this->jornadas->filter(fn (Jornada $j) => $j->turno_id === $turno->id
            && $j->estado($this->ahora) === EstadoJornada::EnCurso)->values();

        if (! $abierto && $adentro->isEmpty()) {
            return null;
        }

        $faltan = $abierto ? FaltantesTurno::consultar(
            $turno,
            $fecha,
            TipoMarca::Ingreso,
            $this->jornadas->filter(fn (Jornada $j) => $j->fecha->toDateString() === $fecha && $j->empresa_id === $turno->empresa_id),
        )['trabajadores'] : collect();

        return (object) [
            'turno' => $turno,
            'fecha' => $fecha,
            'horario' => $horario,
            'empezo' => $this->ahora >= $horario->inicio,
            'adentro' => $adentro,
            'faltan' => $faltan,
        ];
    }
}
