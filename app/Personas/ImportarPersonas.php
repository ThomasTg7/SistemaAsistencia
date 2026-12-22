<?php

namespace App\Personas;

use App\Models\Empresa;
use App\Models\Trabajador;
use App\Support\Rut;
use Illuminate\Support\Facades\DB;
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

    /** @var array<string, array{Empresa, array<string, int>}> Empresas activas y sus turnos, por nombre sin tildes. */
    private array $empresas;

    /**
     * @return array{nuevas: list<array<string, mixed>>, existentes: list<string>, errores: list<array{fila: int, nombre: string, mensaje: string}>}
     *
     * @throws ValidationException
     */
    public function leer(string $ruta): array
    {
        $filas = $this->filas($ruta);
        $this->empresas = Empresa::where('is_active', true)->with(['turnos' => fn ($q) => $q->where('activo', true)])->get()
            ->mapWithKeys(fn (Empresa $e) => [ColumnasPersona::clave($e->nombre) => [
                $e, $e->turnos->mapWithKeys(fn ($t) => [ColumnasPersona::clave($t->nombre) => $t->id])->all(),
            ]])->all();
        $registrados = Trabajador::pluck('rut')->flip();

        $resultado = ['nuevas' => [], 'existentes' => [], 'errores' => []];
        $vistos = [];
        foreach ($filas as $numero => $fila) {
            $fila['rut'] = Rut::normalizar($fila['rut'] ?? '');
            $nombre = trim(($fila['nombres'] ?? '').' '.($fila['apellidos'] ?? '')) ?: $fila['rut'];

            if ($registrados->has($fila['rut'])) {
                $resultado['existentes'][] = $nombre;

                continue;
            }
            $error = isset($vistos[$fila['rut']]) ? "El RUT está repetido en la fila {$vistos[$fila['rut']]}." : $this->revisar($fila);
            if ($error !== null) {
                $resultado['errores'][] = ['fila' => $numero, 'nombre' => $nombre, 'mensaje' => $error];

                continue;
            }
            $vistos[$fila['rut']] = $numero;
            $resultado['nuevas'][] = $fila;
        }

        return $resultado;
    }

    /** @param list<array<string, mixed>> $nuevas Las que devolvió leer(). */
    public function guardar(array $nuevas): void
    {
        DB::transaction(fn () => array_walk($nuevas, fn (array $persona) => Trabajador::create($persona)));
    }

    /** Primer error de la fila, o null. Si está bien, agrega empresa_id y turno_id. */
    private function revisar(array &$fila): ?string
    {
        $empresa = trim($fila['empresa'] ?? '');
        $turno = trim($fila['turno'] ?? '');
        if ($empresa === '' || $turno === '') {
            return $empresa === '' ? 'Falta la empresa.' : 'Falta el turno.';
        }
        [$modelo, $turnos] = $this->empresas[ColumnasPersona::clave($empresa)] ?? [null, []];
        if ($modelo === null) {
            return "La empresa \"$empresa\" no existe o está desactivada.";
        }
        $fila['empresa_id'] = $modelo->id;
        $fila['turno_id'] = $turnos[ColumnasPersona::clave($turno)] ?? null;
        if ($fila['turno_id'] === null) {
            return "El turno \"$turno\" no existe en {$modelo->nombre}.";
        }

        return Validator::make($fila, ['rut' => ReglasPersona::rut()] + ReglasPersona::datos(), ReglasPersona::MENSAJES)->errors()->first() ?: null;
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

            return $libro->getSheetByName('Personas') ?? $libro->getSheet(0);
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
            $campo === 'sistema_salud' => mb_strtoupper($texto),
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
