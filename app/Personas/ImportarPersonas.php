<?php

namespace App\Personas;

use App\Models\Empresa;
use App\Models\Trabajador;
use App\Models\Turno;
use App\Support\Actividad;
use App\Support\Rut;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/** Lee un Excel de personas y separa las nuevas, las que ya existen y las filas con error. */
final class ImportarPersonas
{
    public const MAXIMO = 1000;

    /** @var Collection<string, Collection<int, Empresa>> */
    private Collection $empresas;

    public function leer(string $ruta, bool $editable = false): array
    {
        [$filas, $extras, $omitidas, $formulas] = $this->filas($ruta, $editable);
        $resultado = $this->evaluar($filas);
        if ($editable) {
            $resultado['editor'] = [
                'filas' => $filas, 'extras' => $extras, 'omitidas' => $omitidas, 'formulas' => $formulas,
                'titulos' => ColumnasPersona::titulos(),
                'empresas' => $this->empresas->flatten(1)->map(fn ($e) => [
                    'nombre' => $e->nombre, 'turnos' => $e->turnos->pluck('nombre'),
                ])->values(),
            ];
        }

        return $resultado;
    }

    /** Solo se aceptan valores de la planilla. IDs, permisos y estados se resuelven de nuevo. */
    public function preparar(array $filas): array
    {
        $campos = ColumnasPersona::titulos();
        foreach ($filas as $n => &$fila) {
            if (! is_int($n) || $n < 2 || $n > 1048576 || ! is_array($fila) || array_diff_key($fila, $campos)) {
                $this->rechazar('La revisión contiene una fila o columna desconocida.');
            }
            foreach ($fila as &$valor) {
                if ($valor !== null && (! is_string($valor) || mb_strlen($valor) > 32767)) {
                    $this->rechazar("Revisa los datos de la fila $n.");
                }
                $valor = trim($valor ?? '');
                if ($valor === '') {
                    $valor = null;
                }
            }
            unset($valor);
        }
        unset($fila);
        ksort($filas);

        return $filas;
    }

    public function evaluar(array $filas): array
    {
        $this->empresas = Empresa::where('is_active', true)->with(['turnos' => fn ($q) => $q->where('activo', true)])->get()
            ->groupBy(fn (Empresa $e) => ColumnasPersona::clave($e->nombre));
        $ruts = array_map(fn ($fila) => Rut::normalizar($fila['rut'] ?? ''), $filas);
        $registrados = Trabajador::select(Trabajador::CAMPOS_OPERATIVOS)->with(['empresa:id,nombre', 'turnoHabitual:id,nombre'])
            ->withMax('periodosActividad', 'fecha_retiro')
            ->whereIn('rut', $ruts)->get()->keyBy('rut');
        $privados = array_flip(Trabajador::CAMPOS_PRIVADOS);
        $puedePrivados = auth()->user()->can('personas.datos_privados');
        $resultado = ['nuevas' => [], 'existentes' => [], 'inactivas' => [], 'errores' => [], 'revision' => []];
        $vistos = [];
        foreach ($filas as $numero => $fila) {
            $fila['rut'] = Rut::normalizar($fila['rut'] ?? '');
            $fila['fecha_ingreso'] = $this->fecha($fila['fecha_ingreso'] ?? null);
            if (isset($fila['sistema_salud'])) {
                $fila['sistema_salud'] = Str::upper(Str::ascii($fila['sistema_salud']));
            }
            $nombre = trim(($fila['nombres'] ?? '').' '.($fila['apellidos'] ?? '')) ?: $fila['rut'];
            $persona = $registrados->get($fila['rut']);
            $avisos = $errores = [];
            foreach (['nombres', 'apellidos'] as $campo) {
                if (isset($fila[$campo]) && (! preg_match('/\pL/u', $fila[$campo]) || preg_match('/\d/u', $fila[$campo]))) {
                    $avisos[$campo] = "Revisa los $campo. Hay números o faltan letras.";
                }
            }
            if ($persona) {
                $real = trim($persona->nombres.' '.$persona->apellidos);
                if (ColumnasPersona::clave($real) !== ColumnasPersona::clave($nombre)) {
                    $avisos['rut'] = "Este RUT figura como $real. Se conservará la ficha registrada.";
                }
                if ($persona->activo) {
                    foreach (['empresa' => $persona->empresa?->nombre, 'turno' => $persona->turnoHabitual?->nombre,
                        'fecha_ingreso' => substr($persona->fecha_ingreso, 0, 10)] as $campo => $actual) {
                        if (isset($fila[$campo]) && ColumnasPersona::clave($actual ?? '') !== ColumnasPersona::clave($fila[$campo])) {
                            $avisos[$campo] = ColumnasPersona::titulos()[$campo]." en la ficha: $actual. Se conservará este valor.";
                        }
                    }
                }
            }
            if (isset($vistos[$fila['rut']])) {
                $errores['rut'] = "El RUT está repetido en la fila {$vistos[$fila['rut']]}.";
            }
            if (! $persona?->activo) {
                if (! $puedePrivados && array_filter(array_intersect_key($fila, $privados), fn ($v) => $v !== null)) {
                    $errores['privados'] = 'Quita los datos privados o pide a Administración que importe esta fila.';
                }
                $errores += $this->revisar($fila);
                $retiro = $persona?->periodos_actividad_max_fecha_retiro;
                if ($persona && ! isset($errores['fecha_ingreso']) && (! $retiro || $fila['fecha_ingreso'] < substr($retiro, 0, 10))) {
                    $errores['fecha_ingreso'] = $retiro ? "El reingreso debe ser el $retiro o después." : 'Revisa el retiro pendiente en la ficha.';
                }
                if ($persona && isset($fila['turno_id']) && ($persona->empresa_id !== $fila['empresa_id'] || $persona->turno_id !== $fila['turno_id'])) {
                    $errores['turno'] = 'La ficha inactiva tiene otra empresa o turno. Revísala antes del reingreso.';
                }
            }
            $estado = 'error';
            if ($errores) {
                $resultado['errores'][] = ['fila' => $numero, 'nombre' => $nombre, 'mensaje' => reset($errores)];
            } else {
                $vistos[$fila['rut']] = $numero;
                if ($persona?->activo) {
                    $estado = 'existente';
                    $resultado['existentes'][] = $nombre;
                } elseif ($persona) {
                    $estado = 'reingreso';
                    $resultado['inactivas'][] = ['id' => $persona->id, 'nombre' => $nombre, 'fecha_ingreso' => $fila['fecha_ingreso'],
                        'empresa_id' => $persona->empresa_id, 'turno_id' => $persona->turno_id];
                } else {
                    $estado = 'nueva';
                    $resultado['nuevas'][] = $fila;
                }
            }
            $resultado['revision'][$numero] = compact('estado', 'errores', 'avisos');
        }

        return $resultado;
    }

    /** @param list<array<string, mixed>> $nuevas Las que devolvió leer(). */
    public function guardar(array $nuevas): void
    {
        DB::transaction(function () use ($nuevas) {
            $empresas = Empresa::whereIn('id', array_column($nuevas, 'empresa_id'))->where('is_active', true)->orderBy('id')->sharedLock()->pluck('id');
            $turnos = Turno::whereIn('id', array_column($nuevas, 'turno_id'))->where('activo', true)->orderBy('id')->sharedLock()->pluck('empresa_id', 'id');
            foreach ($nuevas as $persona) {
                if (! $empresas->contains($persona['empresa_id']) || $turnos->get($persona['turno_id']) !== $persona['empresa_id']) {
                    $this->rechazar('La empresa o el turno cambió. Vuelve a revisar la planilla.');
                }
                Trabajador::create($persona);
            }
            Actividad::registrar('Personas importadas', null, ['cantidad' => count($nuevas)]);
        });
    }

    private function revisar(array &$fila): array
    {
        $errores = [];
        if ($error = $this->asignar($fila)) {
            $errores[isset($fila['empresa_id']) ? 'turno' : 'empresa'] = $error;
        }
        if (empty($fila['turno'])) {
            $errores['turno'] = 'Falta el turno.';
        }
        $mensajes = Validator::make($fila, ['rut' => ReglasPersona::rut()] + ReglasPersona::datos(), ReglasPersona::MENSAJES)->errors();

        return $errores + array_map(fn ($lista) => $lista[0], $mensajes->toArray());
    }

    private function asignar(array &$fila): ?string
    {
        $empresa = trim($fila['empresa'] ?? '');
        $turno = trim($fila['turno'] ?? '');
        if ($empresa === '') {
            return 'Falta la empresa.';
        }
        $empresas = $this->empresas->get(ColumnasPersona::clave($empresa));
        if ($empresas === null) {
            return "La empresa \"$empresa\" no existe o está desactivada.";
        }
        $modelo = $this->coincidencia($empresas, $empresa);
        if ($modelo === null) {
            return 'Hay varias empresas con un nombre similar. Escribe el nombre exacto de la empresa.';
        }
        $fila['empresa_id'] = $modelo->id;
        if ($turno === '') {
            return 'Falta el turno.';
        }
        $clave = ColumnasPersona::clave($turno);
        $turnos = $modelo->turnos->filter(fn ($t) => ColumnasPersona::clave($t->nombre) === $clave);
        if ($turnos->isEmpty()) {
            return "El turno \"$turno\" no existe en {$modelo->nombre}.";
        }
        $fila['turno_id'] = $this->coincidencia($turnos, $turno)?->id;
        if ($fila['turno_id'] === null) {
            return 'Hay varios turnos con un nombre similar. Escribe el nombre exacto del turno.';
        }

        return null;
    }

    /** Si dos nombres se normalizan igual, nunca asignar el último por defecto. */
    private function coincidencia(Collection $grupo, string $nombre): ?object
    {
        return $grupo->count() === 1 ? $grupo->first() : $grupo->first(fn ($item) => $item->nombre === $nombre);
    }

    private function filas(string $ruta, bool $editable): array
    {
        $hoja = $this->abrir($ruta);
        [$inicio, $columnas, $omitidas] = $this->encabezado($hoja, $editable);
        $titulos = ColumnasPersona::titulos();
        if (! $editable && ($faltan = array_diff(ColumnasPersona::OBLIGATORIAS, $columnas))) {
            $this->rechazar('Faltan columnas: '.implode(', ', array_map(fn ($c) => $titulos[$c], $faltan)).'.');
        }

        $filas = $extras = $formulas = [];
        $fin = $hoja->getHighestDataRow();
        for ($n = $inicio + 1; $n <= $fin; $n++) {
            $fila = array_fill_keys($columnas, null);
            $extra = [];
            foreach ($columnas + $omitidas as $letra => $titulo) {
                $campo = $columnas[$letra] ?? null;
                if (! $hoja->cellExists("$letra$n")) {
                    continue;
                }
                $celda = $hoja->getCell("$letra$n");
                $valor = $this->texto($celda, $campo ?? '');
                if ($celda->isFormula() && $valor === null) {
                    $formulas[$n][$campo ?? $letra] = $letra.$n;
                }
                if ($campo === null) {
                    $extra[$letra] = $valor;
                } else {
                    $fila[$campo] = $valor;
                }
            }
            if (isset($formulas[$n]) || array_filter($fila + $extra, fn ($v) => $v !== null)) {
                $filas[$n] = $fila;
                if ($extra) {
                    $extras[$n] = $extra;
                }
            }
            if (count($filas) > self::MAXIMO) {
                $this->rechazar('El Excel supera las '.self::MAXIMO.' personas. Divídelo en varios archivos.');
            }
        }
        if (! $filas) {
            $this->rechazar('El Excel no tiene personas.');
        }

        return [$filas, $extras, $omitidas, $formulas];
    }

    private function abrir(string $ruta): Worksheet
    {
        try {
            $lector = IOFactory::createReader(IOFactory::identify($ruta, ['Xlsx', 'Xls']));
            $lector->setReadDataOnly(true);
            $libro = $lector->load($ruta);

            foreach ($libro->getWorksheetIterator() as $hoja) {
                if (ColumnasPersona::clave($hoja->getTitle()) === 'personas') {
                    return $hoja;
                }
            }

            return $libro->getSheet(0);
        } catch (Throwable) {
            $this->rechazar('No se pudo leer el archivo. Guárdalo como Excel (.xlsx) y súbelo de nuevo.');
        }
    }

    /** Prioriza RUT y permite asignar un encabezado desconocido en el editor. */
    private function encabezado(Worksheet $hoja, bool $editable): array
    {
        $mejor = null;
        foreach ($hoja->getRowIterator(1, min(10, $hoja->getHighestDataRow())) as $fila) {
            $columnas = $omitidas = [];
            $celdas = $fila->getCellIterator();
            $celdas->setIterateOnlyExistingCells(true);
            foreach ($celdas as $celda) {
                $titulo = (string) $this->texto($celda, '');
                $campo = ColumnasPersona::campo($titulo);
                if ($campo !== null && ! in_array($campo, $columnas)) {
                    $columnas[$celda->getColumn()] = $campo;
                } elseif ($editable && $titulo !== '') {
                    $omitidas[$celda->getColumn()] = $titulo;
                }
            }
            if (in_array('rut', $columnas)) {
                return [$fila->getRowIndex(), $columnas, $omitidas];
            }
            if ($editable && count($columnas) > count($mejor[1] ?? [])) {
                $mejor = [$fila->getRowIndex(), $columnas, $omitidas];
            }
        }
        if ($mejor) {
            return $mejor;
        }
        $this->rechazar('No encontré la columna RUT. Usa la plantilla o revisa los títulos de tu Excel.');
    }

    private function texto(Cell $celda, string $campo): ?string
    {
        // De una fórmula se usa el resultado que guardó Excel; nunca se calcula aquí.
        $valor = $celda->isFormula() ? $celda->getOldCalculatedValue() : $celda->getValue();
        if ($campo === 'fecha_ingreso' && is_numeric($valor) && ! is_string($valor)) {
            return $this->fecha($valor);
        }
        $texto = is_float($valor) && floor($valor) === $valor ? sprintf('%.0f', $valor) : trim((string) $valor);

        return match (true) {
            $texto === '' => null,
            $campo === 'sistema_salud' => Str::upper(Str::ascii($texto)),
            default => $texto,
        };
    }

    /** Fecha como 2026-12-31. Un texto que no es fecha se devuelve igual, para que la validación lo informe. */
    private function fecha(mixed $valor): ?string
    {
        if (is_int($valor) || is_float($valor)) {
            return $valor > 0 && $valor < 100000 ? Date::excelToDateTimeObject($valor)->format('Y-m-d') : 'inválida';
        }
        $texto = trim((string) $valor);
        if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $texto, $p)) {
            [$dia, $mes, $anio] = [(int) $p[1], (int) $p[2], (int) $p[3]];
        } elseif (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $texto, $p)) {
            [$anio, $mes, $dia] = [(int) $p[1], (int) $p[2], (int) $p[3]];
        } else {
            return $texto === '' ? null : 'inválida';
        }

        return checkdate($mes, $dia, $anio) ? sprintf('%04d-%02d-%02d', $anio, $mes, $dia) : 'inválida';
    }

    private function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages(['archivo' => $mensaje]);
    }
}
