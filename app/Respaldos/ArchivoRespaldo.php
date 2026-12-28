<?php

namespace App\Respaldos;

use Illuminate\Filesystem\Filesystem;
use ZipArchive;

final class ArchivoRespaldo
{
    private const MANIFIESTO = 'manifiesto.json';

    public function __construct(private Filesystem $archivos) {}

    public static function claveDisponible(): bool
    {
        $clave = config('respaldos.clave');

        return is_string($clave) && preg_match('/\A[a-f0-9]{64}\z/i', $clave) === 1;
    }

    public function preparar(string $directorio, array $inventario): string
    {
        $clave = $this->clave();
        $this->copiarIdentidad($directorio, $inventario['logo']);
        $manifiesto = ['version' => 1, ...$inventario, 'archivos' => []];
        foreach (['tablas', 'identidad'] as $carpeta) {
            foreach ($this->archivos->files("$directorio/$carpeta") as $archivo) {
                $nombre = $carpeta.'/'.$archivo->getFilename();
                $this->validarRuta($nombre);
                $manifiesto['archivos'][$nombre] = [
                    'bytes' => $archivo->getSize(),
                    'sha256' => hash_file('sha256', $archivo->getPathname()),
                ];
            }
        }

        $destino = "$directorio/copia.zip";
        $zip = new ZipArchive;
        if ($zip->open($destino, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new FalloRespaldo('No se pudo abrir el archivo cifrado.');
        }

        try {
            if (! $zip->addFromString(self::MANIFIESTO, json_encode($manifiesto, JSON_THROW_ON_ERROR))) {
                throw new FalloRespaldo('No se pudo escribir el inventario del respaldo.');
            }
            $this->cifrar($zip, self::MANIFIESTO, $clave);

            foreach ($manifiesto['archivos'] as $nombre => $info) {
                if (! $zip->addFile("$directorio/$nombre", $nombre)) {
                    throw new FalloRespaldo('No se pudo incorporar un archivo a la copia.');
                }
                $this->cifrar($zip, $nombre, $clave);
            }
        } finally {
            $cerrado = @$zip->close();
        }

        if (! $cerrado) {
            throw new FalloRespaldo('No se pudo completar el archivo cifrado. Comprueba el espacio disponible.');
        }

        $this->verificar($destino);

        return $destino;
    }

    public function verificar(string $archivo, ?string $destino = null): array
    {
        $clave = $this->clave();
        $zip = new ZipArchive;
        if ($zip->open($archivo, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new FalloRespaldo('El archivo de respaldo es ilegible o está incompleto.');
        }

        try {
            $zip->setPassword($clave);
            $manifiesto = $this->leerManifiesto($zip);
            foreach ($manifiesto['archivos'] as $nombre => $info) {
                $this->validarRuta($nombre);
                $stat = $zip->statName($nombre);
                if (($stat['encryption_method'] ?? null) !== ZipArchive::EM_AES_256
                    || ($stat['size'] ?? null) !== ($info['bytes'] ?? null)) {
                    throw new FalloRespaldo('Una entrada no coincide con el inventario cifrado.');
                }
                $huella = $this->leerEntrada($zip, $nombre, $destino);
                if (! is_string($info['sha256'] ?? null) || ! hash_equals($info['sha256'], $huella)) {
                    throw new FalloRespaldo('Falló la verificación de integridad de un archivo.');
                }
            }

            return $manifiesto;
        } finally {
            $zip->close();
        }
    }

    public function verificarClave(string $archivo): void
    {
        $clave = $this->clave();
        $zip = new ZipArchive;
        if ($zip->open($archivo, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new FalloRespaldo('El archivo de respaldo es ilegible o está incompleto.');
        }
        try {
            $zip->setPassword($clave);
            $this->leerManifiesto($zip);
        } finally {
            $zip->close();
        }
    }

    private function clave(): string
    {
        if (! self::claveDisponible()) {
            throw new FalloRespaldo('Configura RESPALDOS_CLAVE para cifrar y comprobar las copias.');
        }
        if (! class_exists(ZipArchive::class) || ! ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256)) {
            throw new FalloRespaldo('La extensión ZIP de PHP no admite cifrado AES-256.');
        }

        return config('respaldos.clave');
    }

    private function cifrar(ZipArchive $zip, string $nombre, string $clave): void
    {
        if (! $zip->setEncryptionName($nombre, ZipArchive::EM_AES_256, $clave)) {
            throw new FalloRespaldo('No se pudo cifrar una entrada del respaldo.');
        }
    }

    private function copiarIdentidad(string $directorio, ?string $logo): void
    {
        $origen = config('respaldos.identidad');
        $this->archivos->makeDirectory("$directorio/identidad", 0700);

        if ($logo === null) {
            return;
        }

        $this->validarRuta("identidad/$logo");
        $archivo = "$origen/$logo";
        if (is_link($origen) || is_link($archivo) || ! is_file($archivo)
            || ! @$this->archivos->copy($archivo, "$directorio/identidad/$logo")) {
            throw new FalloRespaldo('No se pudo incluir el logo que usaba el sistema al iniciar la copia.');
        }
    }

    private function validarRuta(string $nombre): void
    {
        if (! preg_match('/\A(?:tablas\/[a-z][a-z0-9_]*\.jsonl|identidad\/[a-zA-Z0-9][a-zA-Z0-9_.-]*)\z/', $nombre)) {
            throw new FalloRespaldo('El respaldo contiene un nombre de archivo incompatible.');
        }
    }

    private function leerManifiesto(ZipArchive $zip): array
    {
        $stat = $zip->statName(self::MANIFIESTO);
        if (($stat['encryption_method'] ?? null) !== ZipArchive::EM_AES_256 || $stat['size'] > 4 * 1024 * 1024) {
            throw new FalloRespaldo('El inventario no es legible o no está cifrado.');
        }

        $contenido = @$zip->getFromName(self::MANIFIESTO);
        if ($contenido === false) {
            throw new FalloRespaldo('La clave no permite leer el inventario cifrado.');
        }
        $manifiesto = json_decode($contenido, true, flags: JSON_THROW_ON_ERROR);
        if (($manifiesto['version'] ?? null) !== 1 || ! is_array($manifiesto['archivos'] ?? null)
            || ! is_array($manifiesto['tablas'] ?? null) || ! is_array($manifiesto['migraciones'] ?? null)
            || ! is_array($manifiesto['secuencias'] ?? null)
            || $zip->numFiles !== 1 + count($manifiesto['archivos'])) {
            throw new FalloRespaldo('El inventario no corresponde al formato del respaldo.');
        }
        foreach ($manifiesto['tablas'] as $tabla => $cantidad) {
            if (! isset($manifiesto['archivos']["tablas/$tabla.jsonl"]) || ! is_int($cantidad) || $cantidad < 0) {
                throw new FalloRespaldo('El inventario de tablas está incompleto.');
            }
        }
        foreach ($manifiesto['secuencias'] as $tabla => $siguiente) {
            if (! isset($manifiesto['tablas'][$tabla]) || ! is_int($siguiente) || $siguiente < 1) {
                throw new FalloRespaldo('El inventario de secuencias de identificadores es inválido.');
            }
        }

        return $manifiesto;
    }

    private function leerEntrada(ZipArchive $zip, string $nombre, ?string $destino): string
    {
        $entrada = @$zip->getStream($nombre);
        if ($entrada === false) {
            throw new FalloRespaldo('No se pudo descifrar un archivo del respaldo.');
        }

        $salida = null;
        try {
            if ($destino !== null) {
                $this->archivos->ensureDirectoryExists(dirname("$destino/$nombre"), 0700);
                $salida = @fopen("$destino/$nombre", 'xb');
                if ($salida === false) {
                    throw new FalloRespaldo('No se pudo escribir un archivo en el destino aislado.');
                }
            }
            $huella = hash_init('sha256');
            while (! feof($entrada)) {
                $bloque = @fread($entrada, 65536);
                if ($bloque === false || ($bloque === '' && ! feof($entrada))) {
                    throw new FalloRespaldo('No se pudo comprobar todo el contenido cifrado.');
                }
                hash_update($huella, $bloque);
                if ($salida && @fwrite($salida, $bloque) !== strlen($bloque)) {
                    throw new FalloRespaldo('No hay espacio para extraer el respaldo.');
                }
            }

            return hash_final($huella);
        } finally {
            fclose($entrada);
            if ($salida) {
                fclose($salida);
            }
        }
    }
}
