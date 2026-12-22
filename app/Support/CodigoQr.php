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
        $qr = new QrCode($rut, new Encoding('UTF-8'), ErrorCorrectionLevel::High, 300, 10, RoundBlockSizeMode::Margin);
        File::put(public_path($ruta), (new PngWriter)->write($qr)->getString());

        return $ruta;
    }
}
