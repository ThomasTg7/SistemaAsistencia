<?php

namespace App\Support;

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;

/** Imagen QR de la credencial: contiene solo el RUT. */
final class CodigoQr
{
    /** Contenido de la imagen, sin guardarla. */
    public static function png(string $rut): string
    {
        $qr = new QrCode($rut, new Encoding('UTF-8'), ErrorCorrectionLevel::High, 300, 10, RoundBlockSizeMode::Margin);

        return (new PngWriter)->write($qr)->getString();
    }
}
