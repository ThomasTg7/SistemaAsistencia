<?php

namespace App\Respaldos;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;

final class BaseRespaldo
{
    private const EXCLUIDAS = [
        'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations',
        'password_reset_tokens', 'respaldos', 'sessions',
    ];

    public function copiar(string $directorio): array
    {
        $db = DB::connection();
        $pdo = $db->getPdo();
        $motor = $db->getDriverName();
        $mysql = in_array($motor, ['mysql', 'mariadb'], true);

        if ((! $mysql && $motor !== 'sqlite') || ($mysql && $db->transactionLevel() !== 0)) {
            throw new FalloRespaldo('El motor o la conexión no permiten iniciar una copia consistente.');
        }

        if ($mysql) {
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }

        $buffer = $mysql ? $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY) : null;

        try {
            return $db->transaction(function () use ($db, $pdo, $mysql, $motor, $directorio) {
                $migraciones = $db->table('migrations')->orderBy('migration')->pluck('migration')->all();
                $tablas = $this->tablas($db);
                $logo = in_array('ajustes', array_column($tablas, 'name'), true)
                    ? $db->table('ajustes')->where('id', 1)->value('logo') : null;
                $secuencias = $this->secuencias($db, array_column($tablas, 'name'), $mysql);
                $conteos = [];

                if ($mysql) {
                    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                }

                foreach ($tablas as $tabla) {
                    if ($mysql && strtolower($tabla['engine'] ?? '') !== 'innodb') {
                        throw new FalloRespaldo('La base contiene tablas que no usan InnoDB.');
                    }

                    $nombre = $tabla['name'];
                    $conteos[$nombre] = $this->copiarTabla($db, $nombre, "$directorio/tablas/$nombre.jsonl");
                }

                return ['motor' => $motor, 'migraciones' => $migraciones, 'tablas' => $conteos, 'secuencias' => $secuencias, 'logo' => $logo];
            });
        } finally {
            if ($mysql) {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffer);
            }
        }
    }

    public function restaurar(Connection $db, string $directorio, array $inventario): void
    {
        $migraciones = $db->table('migrations')->orderBy('migration')->pluck('migration')->all();
        if ($migraciones !== $inventario['migraciones']) {
            throw new FalloRespaldo('Para restaurar esta copia se necesita la versión del esquema registrada en el respaldo.');
        }

        $tablas = array_column($this->tablas($db), 'name');
        $conteos = $inventario['tablas'];
        if (array_diff($tablas, array_keys($conteos)) || array_diff(array_keys($conteos), $tablas)) {
            throw new FalloRespaldo('Las tablas del destino de ensayo no coinciden con el respaldo.');
        }

        $sqlite = $db->getDriverName() === 'sqlite';
        $secuencias = $inventario['secuencias'];
        $db->transaction(function () use ($db, $directorio, $conteos, $tablas, $sqlite, $secuencias) {
            $nombres = $sqlite ? $tablas : $this->ordenDeDependencias($db, $tablas);
            if ($sqlite) {
                $db->statement('PRAGMA defer_foreign_keys = ON');
            }

            foreach (array_reverse($nombres) as $tabla) {
                $db->table($tabla)->delete();
            }

            foreach ($nombres as $tabla) {
                $filas = $this->restaurarTabla($db, $tabla, "$directorio/tablas/$tabla.jsonl");
                if ($filas !== $conteos[$tabla] || $db->table($tabla)->count() !== $filas) {
                    throw new FalloRespaldo('La cantidad de filas restauradas no coincide con el inventario.');
                }
            }

            if ($sqlite && ($db->select('PRAGMA foreign_key_check') !== []
                || $db->selectOne('PRAGMA quick_check')->quick_check !== 'ok')) {
                throw new FalloRespaldo('SQLite detectó un problema de integridad en el ensayo.');
            }
            if ($sqlite) {
                foreach ($secuencias as $tabla => $siguiente) {
                    $actual = (int) $db->table('sqlite_sequence')->where('name', $tabla)->value('seq');
                    if ($siguiente > $actual + 1) {
                        $db->table('sqlite_sequence')->where('name', $tabla)->delete();
                        $db->table('sqlite_sequence')->insert(['name' => $tabla, 'seq' => $siguiente - 1]);
                    }
                }
            }
        });

        if (! $sqlite) {
            foreach ($secuencias as $tabla => $siguiente) {
                $nombre = $db->getQueryGrammar()->wrapTable($tabla);
                $db->statement("ALTER TABLE $nombre AUTO_INCREMENT = $siguiente");
            }
        }
    }

    private function tablas(Connection $db): array
    {
        $esquema = $db->getDriverName() === 'sqlite' ? null : $db->getDatabaseName();
        $tablas = array_values(array_filter($db->getSchemaBuilder()->getTables($esquema),
            fn (array $tabla) => ! in_array($tabla['name'], self::EXCLUIDAS, true)));

        foreach ($tablas as $tabla) {
            if (! preg_match('/\A[a-z][a-z0-9_]*\z/', $tabla['name'])) {
                throw new FalloRespaldo('El esquema contiene nombres de tabla incompatibles con el formato del respaldo.');
            }
        }

        return $tablas;
    }

    private function copiarTabla(Connection $db, string $tabla, string $archivo): int
    {
        $salida = @fopen($archivo, 'xb');
        if ($salida === false) {
            throw new FalloRespaldo('No se pudo escribir la copia temporal de la base.');
        }

        $filas = 0;

        try {
            $this->escribir($salida, ['tabla' => $tabla]);
            $consulta = $db->getPdo()->query($db->table($tabla)->toSql());
            try {
                while ($fila = $consulta->fetch(PDO::FETCH_ASSOC)) {
                    if (array_key_exists('remember_token', $fila)) {
                        $fila['remember_token'] = null;
                    }
                    if ($tabla === 'usuarios' && array_key_exists('email_pendiente_token', $fila)) {
                        $fila['email_pendiente'] = null;
                        $fila['email_pendiente_token'] = null;
                        $fila['clave_temporal_vence_at'] = null;
                    }

                    $this->escribir($salida, $fila);
                    $filas++;
                }
            } finally {
                $consulta->closeCursor();
            }
        } finally {
            fclose($salida);
        }

        return $filas;
    }

    private function secuencias(Connection $db, array $tablas, bool $mysql): array
    {
        $siguientes = $mysql
            ? $db->table('information_schema.tables')->where('table_schema', $db->getDatabaseName())
                ->whereNotNull('AUTO_INCREMENT')->pluck('AUTO_INCREMENT', 'TABLE_NAME')
            : $db->table('sqlite_sequence')->pluck('seq', 'name')->map(fn ($ultimo) => $ultimo + 1);

        return $siguientes->only($tablas)->map(fn ($siguiente) => (int) $siguiente)->all();
    }

    private function escribir($salida, array $fila): void
    {
        $linea = json_encode($fila, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n";
        if (@fwrite($salida, $linea) !== strlen($linea)) {
            throw new FalloRespaldo('No se pudo guardar la copia temporal. Comprueba el espacio disponible.');
        }
    }

    private function restaurarTabla(Connection $db, string $tabla, string $archivo): int
    {
        $entrada = @fopen($archivo, 'rb');
        if ($entrada === false) {
            throw new FalloRespaldo('Falta un archivo de datos en el respaldo.');
        }

        $filas = 0;
        $lote = [];
        $columnas = $db->getSchemaBuilder()->getColumnListing($tabla);
        $limiteLote = max(1, intdiv(900, count($columnas)));

        try {
            if (json_decode(fgets($entrada) ?: '', true, flags: JSON_THROW_ON_ERROR) !== ['tabla' => $tabla]) {
                throw new FalloRespaldo('Un archivo de datos no corresponde a su tabla.');
            }
            while (($linea = fgets($entrada)) !== false) {
                $fila = json_decode($linea, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($fila) || array_diff($columnas, array_keys($fila)) || array_diff(array_keys($fila), $columnas)) {
                    throw new FalloRespaldo('Las columnas de una tabla no coinciden con el respaldo.');
                }
                ksort($fila);
                $lote[] = $fila;
                $filas++;

                if (count($lote) === $limiteLote) {
                    $db->table($tabla)->insert($lote);
                    $lote = [];
                }
            }
            if ($lote) {
                $db->table($tabla)->insert($lote);
            }
        } finally {
            fclose($entrada);
        }

        return $filas;
    }

    private function ordenDeDependencias(Connection $db, array $tablas): array
    {
        $pendientes = [];
        foreach ($tablas as $tabla) {
            $pendientes[$tabla] = array_unique(array_column($db->getSchemaBuilder()->getForeignKeys($tabla), 'foreign_table'));
        }

        $orden = [];
        while ($pendientes !== []) {
            $disponibles = array_filter($pendientes, fn (array $referencias) => array_diff($referencias, $orden) === []);
            if ($disponibles === []) {
                throw new FalloRespaldo('El destino contiene dependencias de tablas que requieren un ensayo especializado.');
            }
            $orden = [...$orden, ...array_keys($disponibles)];
            $pendientes = array_diff_key($pendientes, $disponibles);
        }

        return $orden;
    }
}
