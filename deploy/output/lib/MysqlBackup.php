<?php
/**
 * MysqlBackup — volcado y restauración para MySQL / MariaDB.
 *
 * Volcado: con `mysqldump` (o `mariadb-dump`) si el hosting deja ejecutarlo;
 * si no, con PHP leyendo fila a fila. En ambos casos los valores binarios van
 * en hexadecimal y solo entran las tablas de la aplicación.
 *
 * Restauración: el volcado se carga en tablas `zz_rst_*`. Cuando están
 * completas se intercambian con las activas en un único RENAME TABLE, que es
 * atómico. Si el proceso muere antes, la base activa no se ha tocado.
 */
final class MysqlBackup
{
    private const STAGING = 'zz_rst_';
    private const RETIRED = 'zz_old_';
    private const REQUIRED_TABLES = ['audits', 'settings'];
    private const INSERT_BYTES = 524288;

    public static function sizeBytes(Database $db): int
    {
        return (int) $db->scalar(
            'SELECT COALESCE(SUM(data_length), 0) FROM information_schema.tables WHERE table_schema = DATABASE()'
        );
    }

    /** Escribe en $dest un volcado completo y lo comprueba. */
    public static function dump(Database $db, string $dest): void
    {
        $tables = self::appTables($db);
        if (self::dumpNative($tables, $dest)) {
            try {
                self::assertComplete(self::inspect($dest), $tables);
                return;
            } catch (RuntimeException $e) {
                Logger::warning('Volcado nativo descartado, se usa el de PHP: ' . $e->getMessage());
            }
        }
        self::dumpPhp($db, $tables, $dest);
        self::assertComplete(self::inspect($dest), $tables);
    }

    /**
     * @param callable $beforeSwap se llama con los datos ya cargados y
     *                             validados, antes de tocar las tablas activas
     * @return array{statementsExecuted:int,tables:int,rows:int}
     */
    public static function restore(Database $db, string $path, callable $beforeSwap): array
    {
        $info = self::inspect($path);
        self::assertComplete($info, self::REQUIRED_TABLES);

        $pdo = $db->getPdo();
        try {
            self::dropPrefixed($db, self::STAGING);
            $pdo->exec("SET NAMES {$info['charset']}");
            $pdo->exec("SET time_zone = '+00:00'");
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0, UNIQUE_CHECKS = 0');
            // Los volcados llevan ids explícitos, incluido el 0.
            $pdo->exec("SET SESSION sql_mode = 'NO_AUTO_VALUE_ON_ZERO,NO_ENGINE_SUBSTITUTION'");
            [$rows, $foreignKeys] = self::loadStaging($pdo, $path, $info);
            self::resetSession($pdo);

            $beforeSwap();
            self::swap($db, array_keys($info['tables']), $foreignKeys);
        } finally {
            self::resetSession($pdo);
            self::dropPrefixed($db, self::STAGING);
        }
        return ['statementsExecuted' => $info['statements'], 'tables' => count($info['tables']), 'rows' => $rows];
    }

    // ─── Volcado ──────────────────────────────────────────────────────

    /** Volcado con el programa del servidor. false = no disponible o falló. */
    private static function dumpNative(array $tables, string $dest): bool
    {
        if (!self::canExec()) return false;
        $options = [
            'user' => env('DB_USER', ''),
            'password' => env('DB_PASSWORD', ''),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '3306'),
        ];
        // PHP y mysqldump pueden traer rutas de socket distintas.
        $socket = (string) ini_get('pdo_mysql.default_socket');
        if ($options['host'] === 'localhost' && $socket !== '' && file_exists($socket)) {
            $options['socket'] = $socket;
        }
        $conf = "[client]\n";
        foreach ($options as $key => $value) {
            if ((string) $value !== '') $conf .= $key . '="' . addcslashes((string) $value, "\\\"\n\r\t") . "\"\n";
        }

        // La contraseña va en un archivo 0600, no en la línea de comandos (se
        // vería en la lista de procesos). stderr va aparte: mezclado con el
        // volcado, un aviso de mysqldump lo deja imposible de restaurar.
        $confFile = self::privateTemp($conf);
        $errFile = self::privateTemp('');
        try {
            foreach (['mysqldump', 'mariadb-dump'] as $bin) {
                $cmd = implode(' ', [
                    $bin,
                    '--defaults-file=' . escapeshellarg($confFile),
                    '--single-transaction --quick --hex-blob --no-tablespaces --skip-triggers --skip-add-locks',
                    '--default-character-set=utf8mb4 --max-allowed-packet=256M',
                    // Solo las entiende mysqldump de Oracle; "loose" las hace opcionales.
                    '--loose-column-statistics=0 --loose-set-gtid-purged=OFF',
                    escapeshellarg((string) env('DB_NAME', '')),
                    implode(' ', array_map('escapeshellarg', $tables)),
                    '> ' . escapeshellarg($dest),
                    '2> ' . escapeshellarg($errFile),
                ]);
                $output = [];
                $code = 1;
                @exec($cmd, $output, $code);
                if ($code === 0 && is_file($dest) && filesize($dest) > 0) return true;
                if ($code !== 127) {
                    $error = trim((string) @file_get_contents($errFile, false, null, 0, 500));
                    Logger::warning("$bin terminó con código $code: $error");
                }
            }
            return false;
        } finally {
            @unlink($confFile);
            @unlink($errFile);
        }
    }

    /** Volcado con PHP: una fila en memoria a la vez y todo del mismo instante. */
    private static function dumpPhp(Database $db, array $tables, string $dest): void
    {
        $f = fopen($dest, 'wb');
        if (!$f) throw new RuntimeException(Backup::msg('write_failed'));
        $write = function (string $s) use ($f): void {
            if (fwrite($f, $s) !== strlen($s)) throw new RuntimeException(Backup::msg('write_failed'));
        };

        $binary = [];
        foreach ($tables as $t) {
            $cols = $db->query(
                "SELECT COLUMN_NAME AS c, DATA_TYPE AS t FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?",
                [$t]
            );
            foreach ($cols as $c) {
                $binary[$t][$c['c']] = (bool) preg_match('/blob|binary|^bit$|geometry/i', (string) $c['t']);
            }
        }

        $pdo = $db->getPdo();
        $write("-- Imagina Audit backup\n-- driver: mysql\n-- created: " . date('c') . "\n");
        $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
        $total = 0;
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        try {
            foreach ($tables as $t) {
                $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM);
                $write("DROP TABLE IF EXISTS `$t`;\n{$create[1]};\n");

                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                $stmt = $pdo->query("SELECT * FROM `$t`");
                $head = null;
                $batch = '';
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $head ??= "INSERT INTO `$t` (`" . implode('`,`', array_keys($row)) . '`) VALUES ';
                    $vals = [];
                    foreach ($row as $col => $v) {
                        if ($v === null) $vals[] = 'NULL';
                        elseif ($binary[$t][$col] && $v !== '') $vals[] = '0x' . bin2hex((string) $v);
                        else $vals[] = $pdo->quote((string) $v);
                    }
                    $batch .= ($batch === '' ? $head : ',') . '(' . implode(',', $vals) . ')';
                    $total++;
                    if (strlen($batch) > self::INSERT_BYTES) {
                        $write("$batch;\n");
                        $batch = '';
                    }
                }
                $stmt->closeCursor();
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
                $write(($batch === '' ? '' : "$batch;\n") . "\n");
            }
            $write("SET FOREIGN_KEY_CHECKS = 1;\n-- Dump completed rows=$total\n");
        } finally {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            $pdo->exec('COMMIT');
            fclose($f);
        }
    }

    // ─── Validación ───────────────────────────────────────────────────

    /**
     * Recorre el volcado entero sin ejecutar nada.
     *
     * @return array{statements:int,tables:array<string,true>,charset:string,expectedRows:?int}
     */
    private static function inspect(string $path): array
    {
        $reader = new SqlDumpReader($path, true);
        $info = ['statements' => 0, 'tables' => [], 'charset' => 'utf8mb4', 'expectedRows' => null];
        $last = '';
        foreach ($reader->statements() as $sql) {
            $info['statements']++;
            $last = $sql;
            if ($name = self::createdTable($sql)) {
                $info['tables'][$name] = true;
            } elseif ($target = self::insertTarget($sql)) {
                if (!isset($info['tables'][$target[0]])) throw new RuntimeException(Backup::msg('corrupt'));
            } elseif (preg_match('/^(?:\/\*!\d+ )?SET NAMES (\w+)/i', $sql, $m)) {
                $info['charset'] = $m[1];
            } elseif (!preg_match('/^(?:\/\*!|SET |DROP TABLE |LOCK TABLES |UNLOCK TABLES)/i', $sql)) {
                throw new RuntimeException(Backup::msg('unexpected_statement'));
            }
        }

        // Marca de cierre: sin ella el volcado se cortó a mitad.
        $head = implode("\n", $reader->headComments());
        $marked = str_starts_with($reader->lastComment(), 'Dump completed');
        $isNative = (bool) preg_match('/^(?:MySQL|MariaDB) dump /m', $head);
        $oldPhpEnd = !$isNative && preg_match('/^SET FOREIGN_KEY_CHECKS = 1$/i', $last);
        if (!$marked && !$oldPhpEnd) throw new RuntimeException(Backup::msg('incomplete'));
        if (preg_match('/^Dump completed rows=(\d+)/', $reader->lastComment(), $m)) {
            $info['expectedRows'] = (int) $m[1];
        }
        return $info;
    }

    private static function assertComplete(array $info, array $tables): void
    {
        $missing = array_diff($tables, array_keys($info['tables']));
        if ($missing) {
            throw new RuntimeException(Backup::msg('missing_tables', ['tables' => implode(', ', $missing)]));
        }
    }

    // ─── Restauración ─────────────────────────────────────────────────

    /** @return array{0:int,1:array<int,array{0:string,1:string}>} filas y claves foráneas a crear */
    private static function loadStaging(PDO $pdo, string $path, array $info): array
    {
        $rows = 0;
        $foreignKeys = [];
        foreach ((new SqlDumpReader($path, true))->statements() as $sql) {
            if ($name = self::createdTable($sql)) {
                // Las claves foráneas se crean tras el intercambio: su nombre es
                // único en la base y las tablas activas todavía lo ocupan.
                $sql = preg_replace_callback(
                    '/^\s*(CONSTRAINT `[^`]+` FOREIGN KEY .+?),?\s*$/m',
                    function ($m) use ($name, &$foreignKeys) {
                        $foreignKeys[] = [$name, $m[1]];
                        return '';
                    },
                    $sql
                );
                $sql = preg_replace('/,\s*\n\)/', "\n)", (string) $sql);
                $pdo->exec((string) preg_replace('/`[^`]+`/', '`' . self::STAGING . $name . '`', (string) $sql, 1));
            } elseif ($target = self::insertTarget($sql)) {
                [$name, $offset] = $target;
                $rows += (int) $pdo->exec('INSERT INTO `' . self::STAGING . $name . '`' . substr($sql, $offset));
            }
        }
        if ($info['expectedRows'] !== null && $rows !== $info['expectedRows']) {
            throw new RuntimeException(Backup::msg('incomplete'));
        }
        return [$rows, $foreignKeys];
    }

    /** Cambia las tablas activas por las cargadas. El RENAME es todo o nada. */
    private static function swap(Database $db, array $tables, array $foreignKeys): void
    {
        $pdo = $db->getPdo();
        self::dropPrefixed($db, self::RETIRED);
        // No esperar para siempre si otra petición retiene una tabla.
        $pdo->exec('SET SESSION lock_wait_timeout = 60');

        $moves = [];
        // Las tablas de la aplicación que la copia no trae también salen: las
        // migraciones las vuelven a crear con el esquema que corresponda.
        foreach (self::appTables($db) as $t) $moves[] = "`$t` TO `" . self::RETIRED . "$t`";
        foreach ($tables as $t) $moves[] = '`' . self::STAGING . "$t` TO `$t`";
        $pdo->exec('RENAME TABLE ' . implode(', ', $moves));

        self::dropPrefixed($db, self::RETIRED);
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($foreignKeys as [$table, $definition]) {
            try {
                $pdo->exec("ALTER TABLE `$table` ADD $definition");
            } catch (PDOException $e) {
                // Los datos ya están repuestos: avisar es mejor que dar por
                // fallida una restauración que sí se aplicó.
                Logger::error("Restauración: no se pudo recrear una clave foránea de $table: " . $e->getMessage());
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    private static function resetSession(PDO $pdo): void
    {
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1, UNIQUE_CHECKS = 1');
        $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
    }

    private static function dropPrefixed(Database $db, string $prefix): void
    {
        $names = array_filter(self::existingTables($db), fn($t) => str_starts_with($t, $prefix));
        if (!$names) return;
        $pdo = $db->getPdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $pdo->exec('DROP TABLE IF EXISTS `' . implode('`, `', $names) . '`');
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    // ─── Utilidades ───────────────────────────────────────────────────

    /** Tablas de la aplicación presentes en la base (que puede ser compartida). */
    private static function appTables(Database $db): array
    {
        $known = ['schema_migrations'];
        foreach (glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [] as $file) {
            preg_match_all('/^CREATE TABLE (?:IF NOT EXISTS )?`?(\w+)/mi', (string) file_get_contents($file), $m);
            $known = array_merge($known, $m[1]);
        }
        return array_values(array_intersect(self::existingTables($db), $known));
    }

    /** @return string[] */
    private static function existingTables(Database $db): array
    {
        return array_map(
            fn($row) => (string) reset($row),
            $db->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME")
        );
    }

    private static function createdTable(string $sql): ?string
    {
        return preg_match('/^CREATE TABLE (?:IF NOT EXISTS )?`([^`]+)`/i', $sql, $m) ? $m[1] : null;
    }

    /** @return array{0:string,1:int}|null tabla y posición donde sigue la sentencia */
    private static function insertTarget(string $sql): ?array
    {
        return preg_match('/^INSERT (?:IGNORE )?INTO `([^`]+)`/i', $sql, $m) ? [$m[1], strlen($m[0])] : null;
    }

    private static function privateTemp(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'iab'); // tempnam crea con permisos 0600
        if ($file === false || file_put_contents($file, $content) === false) {
            throw new RuntimeException(Backup::msg('write_failed'));
        }
        return $file;
    }

    private static function canExec(): bool
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        return function_exists('exec') && !in_array('exec', $disabled, true);
    }
}
