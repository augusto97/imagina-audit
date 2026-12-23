<?php
/**
 * SqliteBackup — copia y reposición de una base SQLite.
 *
 * Copia: `VACUUM INTO` escribe un archivo nuevo con una foto consistente
 * aunque haya otras conexiones escribiendo (modo WAL). Los informes se guardan
 * comprimidos (binario con bytes NUL), por eso no se vuelcan como texto SQL.
 *
 * Reposición: no se cambia el archivo de sitio, porque otros procesos PHP lo
 * tienen abierto. El contenido se trae a la base activa dentro de UNA
 * transacción: o entra todo, o la base queda exactamente como estaba.
 */
final class SqliteBackup
{
    /** Sin estas tablas el archivo no es una copia de esta aplicación. */
    private const REQUIRED_TABLES = ['audits', 'settings'];

    public static function sizeBytes(Database $db): int
    {
        return (int) $db->scalar('PRAGMA page_count') * (int) $db->scalar('PRAGMA page_size');
    }

    /** Escribe en $dest una copia consistente y la comprueba. */
    public static function dump(Database $db, string $dest): void
    {
        $pdo = $db->getPdo();
        if (version_compare((string) $db->scalar('SELECT sqlite_version()'), '3.27.0', '>=')) {
            $pdo->exec('VACUUM INTO ' . $pdo->quote($dest));
        } else {
            self::dumpByCopy($pdo, $dest);
        }

        $copy = self::open($dest);
        self::validate($copy);
        $missing = array_diff(self::tableNames($pdo, 'main'), self::tableNames($copy, 'main'));
        if ($missing) throw new RuntimeException(Backup::msg('verify_failed'));
    }

    /**
     * Copia tabla por tabla para versiones de SQLite sin `VACUUM INTO`. Todas
     * las lecturas van en una transacción, así que ven el mismo instante.
     */
    public static function dumpByCopy(PDO $pdo, string $dest): void
    {
        $objects = self::objects($pdo, 'main');
        $new = self::open($dest);
        foreach ($objects as $o) $new->exec($o['sql']);
        unset($new);

        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->exec('ATTACH DATABASE ' . $pdo->quote($dest) . ' AS backup_dst');
        try {
            $pdo->exec('BEGIN');
            try {
                self::copyRows($pdo, 'main', 'backup_dst', self::tableNames($pdo, 'main'));
                $pdo->exec('COMMIT');
            } catch (Throwable $e) {
                self::rollback($pdo);
                throw $e;
            }
        } finally {
            $pdo->exec('DETACH DATABASE backup_dst');
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    }

    /**
     * Carga en $dest (archivo nuevo) un volcado `.sql`/`.sql.gz` del formato
     * anterior. Los valores se pasan como parámetros, no como texto SQL, para
     * que los informes comprimidos lleguen byte a byte.
     *
     * @return int sentencias procesadas
     */
    public static function importSql(string $path, string $dest): int
    {
        $pdo = self::open($dest);
        $pdo->exec('PRAGMA synchronous = OFF');
        $pdo->exec('BEGIN');
        $count = 0;
        $inserts = [];
        foreach ((new SqlDumpReader($path, false))->statements() as $sql) {
            $count++;
            if (preg_match('/^INSERT INTO `([^`]+)` \((`[^`]+`(?:,`[^`]+`)*)\) VALUES /', $sql, $m)) {
                $key = "$m[1]|$m[2]";
                if (!isset($inserts[$key])) {
                    $marks = implode(',', array_fill(0, substr_count($m[2], ',') + 1, '?'));
                    $inserts[$key] = $pdo->prepare("INSERT INTO `$m[1]` ($m[2]) VALUES ($marks)");
                }
                foreach (SqlDumpReader::parseSqliteValues($sql, strlen($m[0])) as $row) {
                    $inserts[$key]->execute($row);
                }
            } elseif (preg_match('/^CREATE (?:TABLE|INDEX|UNIQUE INDEX)\b/i', $sql)) {
                $pdo->exec($sql);
            } elseif (!preg_match('/^(?:DROP TABLE IF EXISTS `[^`]+`|PRAGMA foreign_keys\b.*)$/i', $sql)) {
                throw new RuntimeException(Backup::msg('unexpected_statement'));
            }
        }
        $inserts = [];
        self::createMissingIndexes($pdo);
        $pdo->exec('COMMIT');
        return $count;
    }

    /**
     * Valida $file y trae su contenido a la base activa en una transacción.
     *
     * @param callable $beforeSwap se llama tras validar y antes de modificar nada
     * @return array{tables:int,rows:int}
     */
    public static function swapIn(Database $db, string $file, callable $beforeSwap): array
    {
        $src = self::open($file);
        self::validate($src);
        $objects = self::objects($src, 'main');
        $tables = self::tableNames($src, 'main');
        unset($src);

        $beforeSwap();

        $pdo = $db->getPdo();
        $pdo->exec('PRAGMA busy_timeout = 20000');
        // Solo tiene efecto fuera de una transacción.
        $pdo->exec('PRAGMA foreign_keys = OFF');
        $pdo->exec('ATTACH DATABASE ' . $pdo->quote($file) . ' AS backup_src');
        try {
            $pdo->exec('BEGIN IMMEDIATE');
            try {
                foreach (self::tableNames($pdo, 'main') as $t) {
                    $pdo->exec('DROP TABLE main.' . self::ident($t));
                }
                foreach ($objects as $o) {
                    if ($o['type'] === 'table') $pdo->exec($o['sql']);
                }
                $rows = self::copyRows($pdo, 'backup_src', 'main', $tables);
                foreach ($objects as $o) {
                    if ($o['type'] !== 'table') $pdo->exec($o['sql']);
                }
                $pdo->exec('COMMIT');
            } catch (Throwable $e) {
                self::rollback($pdo);
                throw $e;
            }
        } finally {
            $pdo->exec('DETACH DATABASE backup_src');
            $pdo->exec('PRAGMA foreign_keys = ON');
            $pdo->exec('PRAGMA busy_timeout = 5000');
        }
        return ['tables' => count($tables), 'rows' => $rows];
    }

    /** @throws RuntimeException si el archivo está dañado o no es de la aplicación */
    public static function validate(PDO $pdo): void
    {
        try {
            $check = $pdo->query('PRAGMA integrity_check(1)')->fetchColumn();
            $tables = self::tableNames($pdo, 'main');
        } catch (PDOException $e) {
            throw new RuntimeException(Backup::msg('corrupt'), 0, $e);
        }
        if ($check !== 'ok') throw new RuntimeException(Backup::msg('corrupt'));
        $missing = array_diff(self::REQUIRED_TABLES, $tables);
        if ($missing) {
            throw new RuntimeException(Backup::msg('missing_tables', ['tables' => implode(', ', $missing)]));
        }
    }

    // ─── Internos ─────────────────────────────────────────────────────

    private static function open(string $file): PDO
    {
        return new PDO("sqlite:$file", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    private static function rollback(PDO $pdo): void
    {
        // Con el disco lleno SQLite ya deshizo la transacción por su cuenta.
        try { $pdo->exec('ROLLBACK'); } catch (PDOException $e) {}
    }

    /** Copia filas y comprueba que llegaron todas. Devuelve cuántas. */
    private static function copyRows(PDO $pdo, string $from, string $to, array $tables): int
    {
        $total = 0;
        foreach ($tables as $t) {
            $id = self::ident($t);
            $pdo->exec("INSERT INTO $to.$id SELECT * FROM $from.$id");
            $a = (int) $pdo->query("SELECT COUNT(*) FROM $from.$id")->fetchColumn();
            $b = (int) $pdo->query("SELECT COUNT(*) FROM $to.$id")->fetchColumn();
            if ($a !== $b) throw new RuntimeException(Backup::msg('verify_failed'));
            $total += $a;
        }
        // Contadores AUTOINCREMENT: sin ellos se reutilizarían ids borrados.
        $hasSeq = fn(string $schema): bool => (bool) $pdo
            ->query("SELECT COUNT(*) FROM $schema.sqlite_master WHERE name = 'sqlite_sequence'")->fetchColumn();
        if ($hasSeq($from) && $hasSeq($to)) {
            $pdo->exec("DELETE FROM $to.sqlite_sequence");
            $pdo->exec("INSERT INTO $to.sqlite_sequence SELECT * FROM $from.sqlite_sequence");
        }
        return $total;
    }

    /** @return array<int,array{type:string,name:string,sql:string}> tablas primero */
    private static function objects(PDO $pdo, string $schema): array
    {
        return $pdo->query(
            "SELECT type, name, sql FROM $schema.sqlite_master
             WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\'
             ORDER BY CASE type WHEN 'table' THEN 0 WHEN 'index' THEN 1 ELSE 2 END, rowid"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return string[] */
    private static function tableNames(PDO $pdo, string $schema): array
    {
        return array_column(array_filter(self::objects($pdo, $schema), fn($o) => $o['type'] === 'table'), 'name');
    }

    private static function ident(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }

    /**
     * Los volcados antiguos no traían los índices: se recrean los que definen
     * las migraciones ya aplicadas en la copia.
     */
    private static function createMissingIndexes(PDO $pdo): void
    {
        $migrations = glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [];
        foreach ($migrations as $file) {
            if (str_ends_with($file, '.down.sql')) continue;
            $sql = (string) file_get_contents($file);
            $sql = preg_replace('/--\{mysql\}.*?--\{\/mysql\}/s', '', $sql) ?? $sql;
            preg_match_all('/^CREATE (?:UNIQUE )?INDEX IF NOT EXISTS [^;]+/mi', $sql, $m);
            foreach ($m[0] as $create) {
                // La tabla o la columna puede ser de una versión posterior a la
                // copia; esa migración se aplicará después y creará su índice.
                try { $pdo->exec($create); } catch (PDOException $e) {}
            }
        }
    }
}
