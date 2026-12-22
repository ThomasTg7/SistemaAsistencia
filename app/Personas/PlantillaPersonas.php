<?php

namespace App\Personas;

use App\Models\Turno;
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
        $this->desplegable($hoja, 'B', 'OFFSET(Listas!$B$1,MATCH($A2,Listas!$A:$A,0)-1,0,COUNTIF(Listas!$A:$A,$A2),1)', 'Elige primero la empresa y después uno de sus turnos.');
        $this->desplegable($hoja, Coordinate::stringFromColumnIndex(array_search('sistema_salud', $campos) + 1), '"FONASA,ISAPRE"', 'Elige FONASA o ISAPRE.');
        $this->instrucciones($libro->createSheet()->setTitle('Instrucciones'));
        $libro->setActiveSheetIndex(0);

        return $libro;
    }

    /** Columnas A y B: cada turno junto a su empresa. Columna D: empresas sin repetir. */
    private function listas(Worksheet $hoja): int
    {
        $turnos = Turno::with('empresa')->where('activo', true)->whereRelation('empresa', 'is_active', true)->orderBy('hora_entrada')->get()
            ->sortBy(fn (Turno $t) => $t->empresa->nombre)->values();
        foreach ($turnos as $i => $turno) {
            $hoja->setCellValueExplicit('A'.($i + 1), $turno->empresa->nombre, DataType::TYPE_STRING);
            $hoja->setCellValueExplicit('B'.($i + 1), $turno->nombre, DataType::TYPE_STRING);
        }
        $empresas = $turnos->pluck('empresa.nombre')->unique()->values();
        foreach ($empresas as $i => $nombre) {
            $hoja->setCellValueExplicit('D'.($i + 1), $nombre, DataType::TYPE_STRING);
        }
        $hoja->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        return max(1, $empresas->count());
    }

    private function desplegable(Worksheet $hoja, string $columna, string $formula, string $error): void
    {
        $hoja->getCell("{$columna}2")->getDataValidation()
            ->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)
            ->setShowErrorMessage(true)->setErrorTitle('Revisa este dato')->setError($error)
            ->setFormula1($formula)->setSqref("{$columna}2:{$columna}".self::ULTIMA_FILA);
    }

    private function instrucciones(Worksheet $hoja): void
    {
        $lineas = [
            'Cómo cargar personas',
            '1. Llena la hoja Personas, una fila por persona. Las columnas con * son obligatorias.',
            '2. Elige la empresa y después el turno en las listas de cada celda.',
            '3. Escribe el RUT con guion, por ejemplo 12345678-5. Los puntos no molestan.',
            '4. Guarda el archivo y súbelo en Personas, botón Cargar Excel. Antes de guardar verás un resumen.',
            'Quienes ya existen en el sistema no se modifican.',
            'Máximo '.ImportarPersonas::MAXIMO.' personas por archivo.',
        ];
        foreach ($lineas as $i => $linea) {
            $hoja->setCellValue('A'.($i + 1), $linea);
        }
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $hoja->getColumnDimension('A')->setWidth(100);
    }
}
