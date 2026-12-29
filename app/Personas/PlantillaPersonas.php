<?php

namespace App\Personas;

use App\Models\Turno;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Excel vacío para cargar personas, con listas desplegables de empresas y turnos vigentes. */
final class PlantillaPersonas
{
    private const ULTIMA_FILA = ImportarPersonas::MAXIMO + 1;

    public function excel(): Spreadsheet
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet()->setTitle('Personas');
        $campos = array_keys(ColumnasPersona::titulos());

        foreach (ColumnasPersona::titulos() as $campo => $titulo) {
            $n = array_search($campo, $campos) + 1;
            $columna = Coordinate::stringFromColumnIndex($n);
            $obligatoria = in_array($campo, ColumnasPersona::OBLIGATORIAS);
            $hoja->setCellValue("{$columna}1", $titulo.($obligatoria ? ' *' : ''));
            $hoja->getColumnDimension($columna)->setWidth(in_array($campo, ['empresa', 'nombres', 'apellidos', 'domicilio']) ? 26 : 19);
            $estilo = $hoja->getStyle("{$columna}1");
            $estilo->getFont()->setBold(true)->getColor()->setARGB($obligatoria ? 'FFFFFFFF' : 'FF0A3F11');
            $estilo->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($obligatoria ? 'FF0F6E1C' : 'FFE4F4E5');
            // Como texto, Excel no borra ceros iniciales ni convierte números largos.
            $hoja->getStyle("{$columna}2:{$columna}".self::ULTIMA_FILA)->getNumberFormat()
                ->setFormatCode($campo === 'fecha_ingreso' ? 'dd/mm/yyyy' : '@');
        }
        $hoja->freezePane('A2');

        $filas = $this->listas($libro->createSheet()->setTitle('Listas'));
        $this->desplegable($hoja, 'A', "Listas!\$D\$1:\$D\$$filas", 'Elige una empresa de la lista.');
        $this->desplegable($hoja, 'B', 'OFFSET(Listas!$B$1,MATCH(Listas!$E2,Listas!$C:$C,0)-1,0,COUNTIF(Listas!$C:$C,Listas!$E2),1)', 'Elige primero la empresa y después uno de sus turnos.');
        $this->desplegable($hoja, Coordinate::stringFromColumnIndex(array_search('sistema_salud', $campos) + 1), '"FONASA,ISAPRE"', 'Elige FONASA o ISAPRE.');
        $this->instrucciones($libro->createSheet()->setTitle('Instrucciones'));
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    /** El libro corregido se escribe como texto para conservar ceros y evitar ejecutar fórmulas. */
    public function corregida(array $filas, array $revision): Spreadsheet
    {
        $libro = $this->excel();
        $hoja = $libro->getSheetByName('Personas');
        $numero = 1;
        foreach ($filas as $n => $fila) {
            $numero++;
            foreach (array_keys(ColumnasPersona::titulos()) as $j => $campo) {
                $celda = $hoja->getCell([$j + 1, $numero]);
                if (isset($fila[$campo])) {
                    $celda->setValueExplicit($fila[$campo], DataType::TYPE_STRING);
                }
                $error = $revision[$n]['errores'][$campo] ?? null;
                $mensaje = $error ?? $revision[$n]['avisos'][$campo] ?? null;
                if ($mensaje) {
                    $celda->getStyle()->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()
                        ->setARGB($error ? 'FFFFDAD5' : 'FFFFEDB4');
                    $hoja->getComment($celda->getCoordinate())->getText()->createTextRun($mensaje);
                }
            }
        }

        return $libro;
    }

    /** C y E comparan los nombres de empresa sin tildes para la lista de turnos. */
    private function listas(Worksheet $hoja): int
    {
        $turnos = Turno::with('empresa')->where('activo', true)->whereRelation('empresa', 'is_active', true)->orderBy('hora_entrada')->get()
            ->sortBy(fn (Turno $t) => $this->claveEmpresa($t->empresa->nombre))->values();
        foreach ($turnos as $i => $turno) {
            $hoja->setCellValueExplicit('A'.($i + 1), $turno->empresa->nombre, DataType::TYPE_STRING);
            $hoja->setCellValueExplicit('B'.($i + 1), $turno->nombre, DataType::TYPE_STRING);
            $hoja->setCellValueExplicit('C'.($i + 1), $this->claveEmpresa($turno->empresa->nombre), DataType::TYPE_STRING);
        }
        $empresas = $turnos->pluck('empresa.nombre')->unique()->values();
        foreach ($empresas as $i => $nombre) {
            $hoja->setCellValueExplicit('D'.($i + 1), $nombre, DataType::TYPE_STRING);
        }
        for ($fila = 2; $fila <= self::ULTIMA_FILA; $fila++) {
            $formula = "UPPER(TRIM(Personas!A$fila))";
            foreach (self::ACENTOS as $original => $simple) {
                $formula = 'SUBSTITUTE('.$formula.',"'.$original.'","'.$simple.'")';
            }
            $hoja->setCellValue("E$fila", '='.$formula);
        }
        $hoja->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        return max(1, $empresas->count());
    }

    private const ACENTOS = ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N'];

    private function claveEmpresa(string $nombre): string
    {
        return strtr(mb_strtoupper(Str::squish($nombre)), self::ACENTOS);
    }

    private function desplegable(Worksheet $hoja, string $columna, string $formula, string $ayuda): void
    {
        $hoja->getCell("{$columna}2")->getDataValidation()
            ->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)
            ->setShowErrorMessage(false)->setShowInputMessage(true)->setPrompt($ayuda)
            ->setFormula1($formula)->setSqref("{$columna}2:{$columna}".self::ULTIMA_FILA);
    }

    private function instrucciones(Worksheet $hoja): void
    {
        $lineas = [
            'Cómo cargar personas',
            '1. Llena la hoja Personas, una fila por persona. Las columnas en verde oscuro con * son obligatorias.',
            '2. Elige la empresa y después el turno en las listas de cada celda.',
            '3. Incluye el dígito verificador del RUT. Puedes escribir 12.345.678-5, 12345678-5 o 123456785.',
            '4. Escribe la fecha de ingreso en formato día/mes/año, por ejemplo 15/12/2026.',
            '5. Guarda el archivo y súbelo en Personas, botón Cargar Excel. Antes de guardar verás un resumen.',
            'Las fichas activas no se modifican. Los reingresos se confirman por separado.',
            'Máximo '.ImportarPersonas::MAXIMO.' personas por archivo.',
            'Obligatorios (*): Empresa, Turno, Nombres, Apellidos, RUT y Fecha de ingreso.',
            'Opcionales: Teléfono, Domicilio, Banco, Tipo de cuenta, Número de cuenta, AFP y Salud.',
            'La empresa y el turno deben estar activos. Si los cambias, vuelve a descargar la plantilla.',
            'Al importar, los títulos, la empresa, el turno y la salud se comparan sin distinguir tildes ni mayúsculas.',
            'En Turno va el nombre, por ejemplo Día, no el horario. En Salud elige FONASA o ISAPRE.',
        ];
        foreach ($lineas as $i => $linea) {
            $hoja->setCellValue('A'.($i + 1), $linea);
        }
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $hoja->getColumnDimension('A')->setWidth(100);
    }
}
