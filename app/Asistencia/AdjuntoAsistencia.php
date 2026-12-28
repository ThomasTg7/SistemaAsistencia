<?php

namespace App\Asistencia;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use ZipArchive;

final class AdjuntoAsistencia
{
    public function generar(Collection $jornadas, CarbonImmutable $ahora, #[\SensitiveParameter] string $clave): string
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet()->setTitle('Asistencia');
        $hoja->fromArray(['ID jornada', 'Fecha', 'RUT', 'Nombres', 'Apellidos', 'Empresa', 'Turno',
            'Entrada', 'Salida', 'Extra', 'Horas extra', 'Estado', 'Correcciones']);
        $hoja->freezePane('A2');
        $hoja->getStyle('A1:M1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $hoja->getStyle('A1:M1')->getFill()->setFillType('solid')->getStartColor()->setRGB('164F44');
        foreach (range('A', 'M') as $col) {
            $hoja->getColumnDimension($col)->setWidth(22);
        }
        foreach ($jornadas as $i => $j) {
            $fila = [$j->id, $j->fecha->toDateString(), $j->trabajador->rut, $j->trabajador->nombres,
                $j->trabajador->apellidos, $j->empresa->nombre, $j->turno->nombre,
                $j->ingreso_at?->format('Y-m-d H:i'), $j->salida_at?->format('Y-m-d H:i'),
                $j->extra_at?->format('Y-m-d H:i'), $j->horas_extra,
                $j->estaVacia() ? 'Anulada' : $j->estado($ahora)->etiqueta(), $j->correcciones_count];
            foreach ($fila as $k => $valor) {
                $hoja->setCellValueExplicit([$k + 1, $i + 2], $valor, is_int($valor) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
        }
        $hoja->setAutoFilter('A1:M'.($jornadas->count() + 1));
        $archivo = tempnam(sys_get_temp_dir(), 'asist-');
        $excel = fopen('php://memory', 'w+b');
        try {
            (new Xlsx($libro))->save($excel);
            rewind($excel);
            $zip = new ZipArchive;
            $nombre = 'Asistencia.xlsx';
            if (! $clave || $zip->open($archivo, ZipArchive::OVERWRITE) !== true
                || ! $zip->addFromString($nombre, stream_get_contents($excel))
                || ! $zip->setEncryptionName($nombre, ZipArchive::EM_AES_256, $clave)
                || ! $zip->close()) {
                throw new RuntimeException('No se pudo proteger el reporte.');
            }

            return file_get_contents($archivo) ?: throw new RuntimeException('Adjunto vacío.');
        } finally {
            $libro->disconnectWorksheets();
            fclose($excel);
            unset($zip);
            if ($archivo && is_file($archivo)) {
                unlink($archivo);
            }
        }
    }
}
