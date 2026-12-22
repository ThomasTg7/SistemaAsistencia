<?php

namespace App\Support;

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\File;

/** Imagen QR de la credencial: contiene solo el RUT. */
final class CodigoQr
{
    /** @return string Ruta relativa a public/, como se guarda en trabajadores.qr_code. */
    public static function guardar(string $rut): string
    {
        $ruta = "qrcodes/$rut.png";
        File::ensureDirectoryExists(public_path('qrcodes'));
        File::put(public_path($ruta), self::png($rut));

        return $ruta;
    }

    /** Contenido de la imagen, sin guardarla. */
    public static function png(string $rut): string
    {
        $qr = new QrCode($rut, new Encoding('UTF-8'), ErrorCorrectionLevel::High, 300, 10, RoundBlockSizeMode::Margin);

        return (new PngWriter)->write($qr)->getString();
    }
}
