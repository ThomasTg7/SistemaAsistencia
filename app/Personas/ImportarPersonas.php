<?php

namespace App\Personas;

use App\Models\Empresa;
use App\Models\Trabajador;
use App\Support\Rut;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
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

    /**
     * @return array{nuevas: list<array<string, mixed>>, existentes: list<string>, inactivas: list<array<string,mixed>>, errores: list<array{fila: int, nombre: string, mensaje: string}>}
     *
     * @throws ValidationException
     */
    public function leer(string $ruta): array
    {
        $filas = $this->filas($ruta);
        $this->empresas = Empresa::where('is_active', true)->with(['turnos' => fn ($q) => $q->where('activo', true)])->get()
            ->groupBy(fn (Empresa $e) => ColumnasPersona::clave($e->nombre));
        $registrados = Trabajador::get(['id', 'rut', 'activo', 'empresa_id', 'turno_id'])->keyBy('rut');
        $privados = array_diff(array_keys(ReglasPersona::datos()), ['nombres', 'apellidos', 'fecha_ingreso']);
        $puedePrivados = auth()->user()->can('personas.datos_privados');

        $resultado = ['nuevas' => [], 'existentes' => [], 'inactivas' => [], 'errores' => []];
        $vistos = [];
        foreach ($filas as $numero => $fila) {
            $fila['rut'] = Rut::normalizar($fila['rut'] ?? '');
            $nombre = trim(($fila['nombres'] ?? '').' '.($fila['apellidos'] ?? '')) ?: $fila['rut'];

            $persona = $registrados->get($fila['rut']);
            if (isset($vistos[$fila['rut']])) {
                $error = "El RUT está repetido en la fila {$vistos[$fila['rut']]}.";
            } elseif ($persona?->activo) {
                $vistos[$fila['rut']] = $numero;
                $resultado['existentes'][] = $nombre;

                continue;
            } elseif (! $puedePrivados && array_filter(array_intersect_key($fila, array_flip($privados)), fn ($v) => $v !== null)) {
                $error = 'Quita los datos privados o pide a Administración que importe esta fila.';
            } else {
                $error = $this->revisar($fila);
                if (! $error && $persona && ($persona->empresa_id !== $fila['empresa_id'] || $persona->turno_id !== $fila['turno_id'])) {
                    $error = 'La ficha inactiva tiene otra empresa o turno. Revísala antes del reingreso.';
                }
            }
            if ($error !== null) {
                $resultado['errores'][] = ['fila' => $numero, 'nombre' => $nombre, 'mensaje' => $error];

                continue;
            }
            $vistos[$fila['rut']] = $numero;
            if ($persona) {
                $resultado['inactivas'][] = ['id' => $persona->id, 'nombre' => $nombre, 'fecha_ingreso' => $fila['fecha_ingreso'],
                    'empresa_id' => $persona->empresa_id, 'turno_id' => $persona->turno_id];
            } else {
                $resultado['nuevas'][] = $fila;
            }
        }

        return $resultado;
    }

    /** @param list<array<string, mixed>> $nuevas Las que devolvió leer(). */
    public function guardar(array $nuevas): void
    {
        DB::transaction(function () use ($nuevas) {
            $empresas = Empresa::whereIn('id', array_column($nuevas, 'empresa_id'))->where('is_active', true)->orderBy('id')->sharedLock()->pluck('id');
            $turnos = \App\Models\Turno::whereIn('id', array_column($nuevas, 'turno_id'))->where('activo', true)->orderBy('id')->sharedLock()->pluck('empresa_id', 'id');
            foreach ($nuevas as $persona) {
                if (! $empresas->contains($persona['empresa_id']) || $turnos->get($persona['turno_id']) !== $persona['empresa_id']) {
                    $this->rechazar('La empresa o el turno cambió. Vuelve a revisar la planilla.');
                }
                Trabajador::create($persona);
            }
            \App\Support\Actividad::registrar('Personas importadas', null, ['cantidad' => count($nuevas)]);
        });
    }

    /** Primer error de la fila, o null. Si está bien, agrega empresa_id y turno_id. */
    private function revisar(array &$fila): ?string
    {
        $empresa = trim($fila['empresa'] ?? '');
        $turno = trim($fila['turno'] ?? '');
        if ($empresa === '' || $turno === '') {
            return $empresa === '' ? 'Falta la empresa.' : 'Falta el turno.';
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
        $clave = ColumnasPersona::clave($turno);
        $turnos = $modelo->turnos->filter(fn ($t) => ColumnasPersona::clave($t->nombre) === $clave);
        if ($turnos->isEmpty()) {
            return "El turno \"$turno\" no existe en {$modelo->nombre}.";
        }
        $fila['turno_id'] = $this->coincidencia($turnos, $turno)?->id;
        if ($fila['turno_id'] === null) {
            return 'Hay varios turnos con un nombre similar. Escribe el nombre exacto del turno.';
        }

        return Validator::make($fila, ['rut' => ReglasPersona::rut()] + ReglasPersona::datos(), ReglasPersona::MENSAJES)->errors()->first() ?: null;
    }

    /** Si dos nombres se normalizan igual, nunca asignar el último por defecto. */
    private function coincidencia(Collection $grupo, string $nombre): ?object
    {
        return $grupo->count() === 1 ? $grupo->first() : $grupo->first(fn ($item) => $item->nombre === $nombre);
    }

    /** @return array<int, array<string, ?string>> Filas con datos, por número de fila del Excel. */
    private function filas(string $ruta): array
    {
        $hoja = $this->abrir($ruta);
        [$inicio, $columnas] = $this->encabezado($hoja);
        $titulos = ColumnasPersona::titulos();
        if ($faltan = array_diff(ColumnasPersona::OBLIGATORIAS, $columnas)) {
            $this->rechazar('Faltan columnas: '.implode(', ', array_map(fn ($c) => $titulos[$c], $faltan)).'.');
        }

        $filas = [];
        for ($n = $inicio + 1; $n <= $hoja->getHighestDataRow(); $n++) {
            $fila = [];
            foreach ($columnas as $letra => $campo) {
                $fila[$campo] = $this->texto($hoja->getCell("$letra$n"), $campo);
            }
            if (array_filter($fila, fn ($v) => $v !== null)) {
                $filas[$n] = $fila;
            }
            if (count($filas) > self::MAXIMO) {
                $this->rechazar('El Excel supera las '.self::MAXIMO.' personas. Divídelo en varios archivos.');
            }
        }

        return $filas ?: $this->rechazar('El Excel no tiene personas.');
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

    /** @return array{int, array<string, string>} Fila de títulos, buscada entre las 10 primeras, y campo de cada columna. */
    private function encabezado(Worksheet $hoja): array
    {
        foreach ($hoja->getRowIterator(1, min(10, $hoja->getHighestDataRow())) as $fila) {
            $columnas = [];
            foreach ($fila->getCellIterator() as $celda) {
                $campo = ColumnasPersona::campo((string) $this->texto($celda, ''));
                if ($campo !== null && ! in_array($campo, $columnas)) {
                    $columnas[$celda->getColumn()] = $campo;
                }
            }
            if (in_array('rut', $columnas)) {
                return [$fila->getRowIndex(), $columnas];
            }
        }
        $this->rechazar('No encontré la columna RUT. Usa la plantilla o revisa los títulos de tu Excel.');
    }

    private function texto(Cell $celda, string $campo): ?string
    {
        // De una fórmula se usa el resultado que guardó Excel; nunca se calcula aquí.
        $valor = $celda->isFormula() ? $celda->getOldCalculatedValue() : $celda->getValue();
        if ($campo === 'fecha_ingreso') {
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
