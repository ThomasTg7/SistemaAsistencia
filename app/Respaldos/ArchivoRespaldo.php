<?php

namespace App\Respaldos;

use Illuminate\Filesystem\Filesystem;
use ZipArchive;

final class ArchivoRespaldo
{
    private const MANIFIESTO = 'manifiesto.json';

    public function __construct(private Filesystem $archivos) {}

    public function preparar(string $directorio, array $inventario): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new FalloRespaldo('La extensión ZIP de PHP no está disponible.');
        }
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

        return $this->escribirZip($directorio, $manifiesto);
    }

    private function escribirZip(string $directorio, array $manifiesto): string
    {
        $destino = "$directorio/copia.zip";
        $zip = new ZipArchive;
        if ($zip->open($destino, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new FalloRespaldo('No se pudo abrir el archivo ZIP.');
        }

        try {
            if (! $zip->addFromString(self::MANIFIESTO, json_encode($manifiesto, JSON_THROW_ON_ERROR))) {
                throw new FalloRespaldo('No se pudo escribir el inventario del respaldo.');
            }

            foreach ($manifiesto['archivos'] as $nombre => $info) {
                if (! $zip->addFile("$directorio/$nombre", $nombre)) {
                    throw new FalloRespaldo('No se pudo incorporar un archivo a la copia.');
                }
            }
        } finally {
            $cerrado = @$zip->close();
        }

        if (! $cerrado) {
            throw new FalloRespaldo('No se pudo completar el archivo ZIP. Comprueba el espacio disponible.');
        }

        $this->verificar($destino);

        return $destino;
    }

    public function verificar(string $archivo, ?string $destino = null): array
    {
        $zip = new ZipArchive;
        if ($zip->open($archivo, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new FalloRespaldo('El archivo de respaldo es ilegible o está incompleto.');
        }

        try {
            $manifiesto = $this->leerManifiesto($zip);
            $metodo = $zip->statName(self::MANIFIESTO)['encryption_method'];
            foreach ($manifiesto['archivos'] as $nombre => $info) {
                $this->validarRuta($nombre);
                $stat = $zip->statName($nombre);
                if (($stat['encryption_method'] ?? null) !== $metodo
                    || ($stat['size'] ?? null) !== ($info['bytes'] ?? null)) {
                    throw new FalloRespaldo('Una entrada no coincide con el inventario.');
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

    public function verificarInventario(string $archivo): void
    {
        $zip = new ZipArchive;
        if ($zip->open($archivo, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw new FalloRespaldo('El archivo de respaldo es ilegible o está incompleto.');
        }
        try {
            $this->leerManifiesto($zip);
        } finally {
            $zip->close();
        }
    }

    // Los ZIP anteriores se convierten solo para la descarga, sin tocar el original.
    public function paraDescarga($flujo)
    {
        $ruta = stream_get_meta_data($flujo)['uri'];
        $zip = new ZipArchive;
        if ($zip->open($ruta, ZipArchive::RDONLY) !== true) {
            throw new FalloRespaldo('No se pudo abrir el respaldo.');
        }
        $metodo = $zip->statName(self::MANIFIESTO)['encryption_method'] ?? null;
        $zip->close();
        if ($metodo === ZipArchive::EM_NONE) {
            return $flujo;
        }

        $directorio = dirname($ruta).'/.descarga-'.bin2hex(random_bytes(16));
        if (! mkdir($directorio, 0700)) {
            throw new FalloRespaldo('No se pudo crear la carpeta temporal.');
        }
        try {
            $inventario = $this->verificar($ruta, $directorio);
            $nuevo = $this->escribirZip($directorio, $inventario);
            $salida = tmpfile();
            $entrada = fopen($nuevo, 'rb');
            if (! $salida || ! $entrada) {
                throw new FalloRespaldo('No se pudo preparar la descarga.');
            }
            try {
                if (stream_copy_to_stream($entrada, $salida) !== fstat($entrada)['size'] || ! rewind($salida)) {
                    throw new FalloRespaldo('No se pudo completar la descarga.');
                }
            } finally {
                fclose($entrada);
            }

            return $salida;
        } finally {
            fclose($flujo);
            $this->archivos->deleteDirectory($directorio);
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
        if (! $stat || $stat['size'] > 4 * 1024 * 1024) {
            throw new FalloRespaldo('El inventario no es legible.');
        }
        if ($stat['encryption_method'] !== ZipArchive::EM_NONE) {
            $clave = config('respaldos.clave');
            if (! is_string($clave) || $clave === '' || ! $zip->setPassword($clave)) {
                throw new FalloRespaldo('Falta la clave de la copia anterior.');
            }
        }

        $contenido = @$zip->getFromName(self::MANIFIESTO);
        if ($contenido === false) {
            throw new FalloRespaldo('No se pudo leer el inventario del respaldo.');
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
            throw new FalloRespaldo('No se pudo leer un archivo del respaldo.');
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
                    throw new FalloRespaldo('No se pudo comprobar todo el contenido.');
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
