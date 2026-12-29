<?php

namespace App\Asistencia;

use App\Models\Jornada;
use App\Models\Trabajador;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Fuente única de datos para historial, Excel y correo diario. */
final class ReporteAsistencia
{
    /** Filtro de los avisos: jornadas cerradas sin salida. */
    public const POR_RESOLVER = 'por_resolver';

    private const SIN_REGISTRO = 'S/R';

    /**
     * Jornadas con al menos una hora, de la más reciente a la más antigua.
     * Las anuladas, que no tienen ninguna, solo aparecen al pedir ese estado.
     *
     * @param  array{empresa_id?: ?int, turno_id?: ?int, rut?: ?string, desde?: ?string, hasta?: ?string, estado?: ?string}  $filtros
     */
    public function consulta(array $filtros): Builder
    {
        $anuladas = ($filtros['estado'] ?? null) === EstadoJornada::Anulada->value;
        $consulta = Jornada::query()
            ->with(['trabajador', 'empresa', 'turno'])
            ->when($anuladas, fn (Builder $q) => $q->whereNull(['ingreso_at', 'salida_at', 'extra_at']), fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNotNull('ingreso_at')->orWhereNotNull('salida_at')->orWhereNotNull('extra_at')))
            ->when($filtros['empresa_id'] ?? null, fn (Builder $q, $id) => $q->where('empresa_id', $id))
            ->when($filtros['turno_id'] ?? null, fn (Builder $q, $id) => $q->where('turno_id', $id))
            ->when($filtros['desde'] ?? null, fn (Builder $q, $fecha) => $q->where('fecha', '>=', $fecha))
            ->when($filtros['hasta'] ?? null, fn (Builder $q, $fecha) => $q->where('fecha', '<=', $fecha))
            ->when($filtros['sin_salida'] ?? false, fn (Builder $q) => $q->whereNotNull('ingreso_at')->whereNull('salida_at'))
            ->when($filtros['rut'] ?? null, fn (Builder $q, $texto) => $q->whereIn('trabajador_id',
                Trabajador::withoutGlobalScope('empresa')->whereIn('id', Jornada::select('trabajador_id'))->buscar($texto)->select('id')
            ))
            ->orderByDesc('fecha')->orderByDesc('id');

        if (($filtros['estado'] ?? null) === self::POR_RESOLVER) {
            return $consulta->porResolver(CarbonImmutable::now());
        }

        return $this->filtrarEstado($consulta, EstadoJornada::tryFrom($filtros['estado'] ?? ''));
    }

    /** @param array<string, mixed> $filtros Los mismos de consulta(). */
    public function excel(array $filtros = [], bool $incluirAusentes = true): Spreadsheet
    {
        $libro = new Spreadsheet;
        $libro->removeSheetByIndex(0);
        $resumen = $this->crearHoja($libro, 'Cuenta de asistencias',
            ['Nombres', 'Apellidos', 'RUT', 'Empresa', 'Turno', 'Año', 'Mes', 'Ingresos', 'Salidas', 'Horas Extras']);
        $bruto = $this->crearHoja($libro, 'Registro Bruto',
            ['Nombres', 'Apellidos', 'RUT', 'Empresa', 'Turno', 'Fecha Turno', 'H. Ingreso', 'H. Salida', 'H. Extras', 'Horas Extras', 'Estado']);
        $optimizada = $this->crearHoja($libro, 'Hoja Optimizada',
            ['Nombres', 'Apellidos', 'RUT', 'Fecha', 'Ingreso', 'Salida', 'Horas Extras']);

        $ahora = CarbonImmutable::now();
        $meses = [];
        $conJornada = [];
        $fila = 2;

        foreach ($this->consulta($filtros)->lazy(1000) as $jornada) {
            /** @var Jornada $jornada */
            $persona = $this->persona($jornada->trabajador);
            $this->escribir($bruto, $fila, [
                ...$persona,
                $jornada->empresa->nombre,
                $jornada->turno->nombre,
                $jornada->fecha,
                $jornada->ingreso_at?->format('H:i') ?? self::SIN_REGISTRO,
                $jornada->salida_at?->format('H:i') ?? self::SIN_REGISTRO,
                $jornada->extra_at?->format('H:i') ?? self::SIN_REGISTRO,
                $jornada->horas_extra,
                $jornada->estado($ahora)->etiqueta(),
            ]);
            $this->escribir($optimizada, $fila, [
                ...$persona,
                $jornada->fecha,
                (int) ($jornada->ingreso_at !== null),
                (int) ($jornada->salida_at !== null),
                $jornada->horas_extra,
            ]);
            self::comentarExtraAnticipada($bruto, "J$fila", $jornada);
            self::comentarExtraAnticipada($optimizada, "G$fila", $jornada);
            $fila++;

            $conJornada[$jornada->trabajador_id] = true;
            $clave = implode('|', [$jornada->trabajador_id, $jornada->turno_id, $jornada->fecha->format('Y-m')]);
            $meses[$clave] ??= [
                ...$persona, $jornada->empresa->nombre, $jornada->turno->nombre,
                $jornada->fecha->year, $jornada->fecha->locale('es')->monthName, 0, 0, 0,
            ];
            $meses[$clave][7] += (int) ($jornada->ingreso_at !== null);
            $meses[$clave][8] += (int) ($jornada->salida_at !== null);
            $meses[$clave][9] += $jornada->horas_extra;
        }

        if ($fila === 2) {
            $this->escribir($bruto, 2, ['No hay registros de asistencia para mostrar.']);
        }

        $filas = [...array_values($meses), ...($incluirAusentes ? $this->sinJornadas($filtros, $conJornada) : [])];
        usort($filas, fn (array $a, array $b) => [$a[1], $a[0], $a[2]] <=> [$b[1], $b[0], $b[2]]);
        foreach ($filas as $i => $valores) {
            $this->escribir($resumen, $i + 2, $valores);
        }

        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    /** Avisa con un comentario de Excel que la extra se marcó antes del fin del turno. El valor de la celda no cambia. */
    public static function comentarExtraAnticipada(Worksheet $hoja, string $celda, Jornada $jornada): void
    {
        $marca = $jornada->extra_at?->startOfMinute();
        if ($marca === null || $marca >= $jornada->fin_programado) {
            return;
        }
        $minutos = (int) $marca->diffInMinutes($jornada->fin_programado);
        $antes = $minutos < 60 ? "$minutos min" : intdiv($minutos, 60).' h '.($minutos % 60).' min';
        $hoja->getComment($celda)->setAuthor('Asistencia')->setWidth('220pt')->setHeight('60pt')->getText()->createText(
            "Extra marcada a las {$marca->format('H:i')}, $antes antes del fin del turno ({$jornada->fin_programado->format('H:i')}). Revisar si corresponde."
        );
    }

    /**
     * Trabajadores sin jornadas en el rango, para que el resumen muestre también las ausencias.
     *
     * @param  array<int, true>  $conJornada
     * @return list<list<mixed>>
     */
    private function sinJornadas(array $filtros, array $conJornada): array
    {
        if (!empty($filtros['estado']) || !empty($filtros['sin_salida'])) {
            return [];
        }

        return Trabajador::query()->activos()->with(['empresa', 'turnoHabitual'])
            ->when($filtros['empresa_id'] ?? null, fn (Builder $q, $id) => $q->where('empresa_id', $id))
            ->when($filtros['turno_id'] ?? null, fn (Builder $q, $id) => $q->where('turno_id', $id))
            ->when($filtros['rut'] ?? null, fn (Builder $q, $texto) => $q->buscar($texto))
            ->get()
            ->reject(fn (Trabajador $t) => isset($conJornada[$t->id]))
            ->map(fn (Trabajador $t) => [
                ...$this->persona($t), $t->empresa?->nombre ?? 'N/A', $t->turnoHabitual?->nombre ?? 'Sin asignar', 'N/A', 'N/A', 0, 0, 0,
            ])
            ->values()->all();
    }

    /** Mismas reglas que Jornada::estado(), expresadas en SQL. */
    private function filtrarEstado(Builder $consulta, ?EstadoJornada $estado): Builder
    {
        if ($estado === null || $estado === EstadoJornada::Anulada) {
            return $consulta;
        }
        $ahora = CarbonImmutable::now('UTC')->startOfMinute()->toDateTimeString();

        return match ($estado) {
            EstadoJornada::Completa => $consulta->whereNotNull('salida_at'),
            EstadoJornada::EnCurso => $consulta->whereNull('salida_at')->where('cierra_at', '>=', $ahora),
            EstadoJornada::Incompleta => $consulta->whereNull('salida_at')->where('cierra_at', '<', $ahora),
        };
    }

    /** @return array{string, string, string} */
    private function persona(Trabajador $trabajador): array
    {
        return [$trabajador->nombres, $trabajador->apellidos, $trabajador->rut];
    }

    /** @param list<string> $encabezados */
    private function crearHoja(Spreadsheet $libro, string $titulo, array $encabezados): Worksheet
    {
        $hoja = $libro->createSheet()->setTitle($titulo);
        $this->escribir($hoja, 1, $encabezados);
        $hoja->getStyle('1:1')->getFont()->setBold(true);
        $hoja->freezePane('A2');
        foreach (array_keys($encabezados) as $i) {
            $hoja->getColumnDimensionByColumn($i + 1)->setWidth($i < 2 ? 25 : 16);
        }

        return $hoja;
    }

    /** Los textos van con tipo explícito: un nombre como "=1+1" nunca se ejecuta como fórmula. */
    private function escribir(Worksheet $hoja, int $fila, array $valores): void
    {
        foreach ($valores as $i => $valor) {
            $celda = $hoja->getCell([$i + 1, $fila]);
            if ($valor instanceof \DateTimeInterface) {
                $celda->setValueExplicit(Date::formattedPHPToExcel((int) $valor->format('Y'), (int) $valor->format('m'), (int) $valor->format('d')), DataType::TYPE_NUMERIC);
                $celda->getStyle()->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_DATE_DDMMYYYY);
            } else {
                $celda->setValueExplicit($valor, is_int($valor) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
        }
    }
}
