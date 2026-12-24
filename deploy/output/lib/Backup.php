<?php
/**
 * Backup — crea, comprueba y restaura copias de la base de datos.
 *
 * Reparto de trabajo:
 *   - Backup (esta clase): archivos, compresión, verificación, rotación y
 *     bloqueo para que no corran dos operaciones a la vez.
 *   - SqliteBackup: copia el archivo completo de la base (`.db.gz`) y lo
 *     repone en una sola transacción. También lee los `.sql.gz` antiguos.
 *   - MysqlBackup: volcado SQL (`.sql.gz`) y restauración en tablas
 *     temporales que se intercambian de golpe.
 *
 * Garantías:
 *   - Una copia solo recibe su nombre definitivo después de comprobarla.
 *   - Al restaurar, la base activa no se toca hasta que el contenido está
 *     cargado y validado aparte, y antes se guarda una copia `pre-restore-…`.
 *
 * Los archivos viven en backend/storage/backups/:
 *   YYYYMMDD-HHMMSS-sqlite.db.gz | YYYYMMDD-HHMMSS-mysql.sql.gz
 *   pre-restore-…  (copia automática previa a una restauración)
 *   pre-update-…   (la crea el actualizador, que también las poda)
 *
 * Retención: las últimas N copias normales (env BACKUP_RETENTION_COUNT,
 * default 10), las últimas 3 `pre-restore-…` y las últimas 4 `auto-…`.
 */
class Backup
{
    private const NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._+-]*\.(?:sql|db)(?:\.gz)?$/';
    private const PRE_RESTORE_KEEP = 3;
    /** Copias automáticas (Housekeeping) que se conservan. */
    public const AUTO_KEEP = 4;
    private const STALE_TEMP_SECONDS = 21600;

    private static ?string $dirOverride = null;

    public static function dir(): string
    {
        $dir = self::$dirOverride ?? dirname(__DIR__) . '/storage/backups';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        return $dir;
    }

    /** Para pruebas: usar otra carpeta (null = la normal). */
    public static function useDir(?string $dir): void
    {
        self::$dirOverride = $dir;
    }

    /** Listado de copias existentes, de la más nueva a la más vieja. */
    public static function list(): array
    {
        return array_map(fn($f) => [
            'filename' => basename($f),
            'sizeBytes' => (int) filesize($f),
            'createdAt' => date('c', (int) filemtime($f)),
            'kind' => self::kind(basename($f)),
        ], self::files());
    }

    /**
     * Ruta absoluta de una copia por su nombre, o null si no existe o el
     * nombre no es el de una copia (evita servir o borrar otros archivos).
     */
    public static function resolve(string $filename): ?string
    {
        if (!preg_match(self::NAME_PATTERN, $filename)) return null;
        $path = self::dir() . '/' . $filename;
        return is_file($path) ? $path : null;
    }

    /**
     * Crea y comprueba una copia del estado actual.
     *
     * @return string ruta absoluta del archivo, que existe y ya fue verificado
     */
    public static function create(Database $db, bool $auto = false): string
    {
        return self::exclusive(function () use ($db, $auto) {
            $path = self::produce($db, $auto ? 'auto-' : '');
            self::rotate([$path]);
            return $path;
        });
    }

    /**
     * Restaura una copia. La base activa no cambia hasta que el contenido del
     * archivo está cargado y validado aparte; si algo falla, queda como estaba.
     *
     * @return array{statementsExecuted:int,tables:int,rows:int,safetyBackup:string,format:string}
     */
    public static function restore(Database $db, string $path): array
    {
        if (!is_file($path)) throw new RuntimeException(self::msg('not_found'));

        return self::exclusive(function () use ($db, $path) {
            if (self::isGzip($path)) self::assertGzipIntact($path);

            $format = self::detectFormat($path);
            $driver = $db->driver();
            if ($format['driver'] !== $driver) {
                throw new RuntimeException(self::msg('wrong_driver', ['backup' => $format['driver'], 'current' => $driver]));
            }

            $safety = '';
            // Se llama cuando el contenido ya está validado, justo antes de
            // cambiar la base activa.
            $beforeSwap = function () use ($db, $path, &$safety): void {
                $safety = self::produce($db, 'pre-restore-');
                self::rotate([$path, $safety]);
            };

            if ($driver === 'sqlite') {
                $tmp = self::tempPath('db');
                try {
                    if ($format['type'] === 'sqlite-file') {
                        self::decompress($path, $tmp);
                        $statements = 0;
                    } else {
                        $statements = SqliteBackup::importSql($path, $tmp);
                    }
                    $result = SqliteBackup::swapIn($db, $tmp, $beforeSwap);
                    $result['statementsExecuted'] = $statements ?: $result['rows'];
                } finally {
                    self::removeSqliteFiles($tmp);
                }
            } else {
                $result = MysqlBackup::restore($db, $path, $beforeSwap);
            }

            // Una copia antigua puede venir de una versión anterior del esquema.
            $db->initSchema();

            return [
                ...$result,
                'safetyBackup' => basename($safety),
                'format' => $format['type'],
            ];
        });
    }

    public static function delete(string $filename): bool
    {
        $path = self::resolve(basename($filename));
        return $path !== null && @unlink($path);
    }

    /**
     * Mantiene solo las copias más recientes. Las `pre-update-…` las poda el
     * actualizador, que sabe cuáles necesita para volver atrás.
     *
     * @param string[] $protect rutas que no se pueden borrar
     */
    public static function rotate(array $protect = []): void
    {
        $keep = function_exists('env') ? (int) env('BACKUP_RETENTION_COUNT', '10') : 10;
        $protect = array_map(fn($p) => basename($p), $protect);
        $groups = ['manual' => [], 'pre-restore' => [], 'auto' => []];
        foreach (self::files() as $file) {
            $kind = self::kind(basename($file));
            if (isset($groups[$kind])) $groups[$kind][] = $file;
        }
        $old = [...array_slice($groups['pre-restore'], self::PRE_RESTORE_KEEP), ...array_slice($groups['auto'], self::AUTO_KEEP)];
        if ($keep > 0) $old = array_merge($old, array_slice($groups['manual'], $keep));
        foreach ($old as $file) {
            if (!in_array(basename($file), $protect, true)) @unlink($file);
        }
    }

    // ─── Creación ─────────────────────────────────────────────────────

    /** Vuelca, comprueba, comprime, vuelve a comprobar y publica el archivo. */
    private static function produce(Database $db, string $prefix): string
    {
        self::cleanStaleTemps();
        $driver = $db->driver();
        $ext = $driver === 'sqlite' ? 'db' : 'sql';
        $raw = self::tempPath($ext);
        $gz = $raw . '.gz';
        $umask = umask(0077); // la copia lleva datos de contacto y hashes
        try {
            if ($driver === 'sqlite') {
                self::assertFreeSpace(SqliteBackup::sizeBytes($db));
                SqliteBackup::dump($db, $raw);
            } else {
                self::assertFreeSpace(MysqlBackup::sizeBytes($db));
                MysqlBackup::dump($db, $raw);
            }

            $useGz = function_exists('gzopen');
            if ($useGz) {
                self::compress($raw, $gz);
                if (self::contentHash($gz) !== hash_file('sha256', $raw)) {
                    throw new RuntimeException(self::msg('verify_failed'));
                }
            }

            $base = self::dir() . '/' . $prefix . date('Ymd-His') . "-$driver";
            $suffix = $useGz ? ".$ext.gz" : ".$ext";
            $final = $base . $suffix;
            for ($n = 2; file_exists($final); $n++) $final = "$base-$n$suffix";
            if (!@rename($useGz ? $gz : $raw, $final)) {
                throw new RuntimeException(self::msg('write_failed'));
            }
            return $final;
        } finally {
            umask($umask);
            @unlink($gz);
            self::removeSqliteFiles($raw);
        }
    }

    private static function compress(string $src, string $dst): void
    {
        $in = fopen($src, 'rb');
        // Nivel 1: casi todo son informes ya comprimidos; subirlo triplica el
        // tiempo y apenas ahorra un 2 %.
        $out = gzopen($dst, 'wb1');
        if (!$in || !$out) throw new RuntimeException(self::msg('write_failed'));
        try {
            while (!feof($in)) {
                $chunk = fread($in, 262144);
                if ($chunk === false) throw new RuntimeException(self::msg('write_failed'));
                if ($chunk !== '' && gzwrite($out, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException(self::msg('write_failed'));
                }
            }
        } finally {
            fclose($in);
            $closed = gzclose($out);
        }
        if (!$closed) throw new RuntimeException(self::msg('write_failed'));
    }

    // ─── Lectura y comprobación ───────────────────────────────────────

    private static function decompress(string $src, string $dst): void
    {
        $in = self::isGzip($src) ? gzopen($src, 'rb') : fopen($src, 'rb');
        $umask = umask(0077);
        $out = fopen($dst, 'wb');
        umask($umask);
        if (!$in || !$out) throw new RuntimeException(self::msg('unreadable'));
        try {
            while (!feof($in)) {
                $chunk = fread($in, 262144);
                if ($chunk === false) throw new RuntimeException(self::msg('unreadable'));
                if ($chunk !== '' && fwrite($out, $chunk) !== strlen($chunk)) {
                    throw new RuntimeException(self::msg('write_failed'));
                }
            }
            if (!fflush($out)) throw new RuntimeException(self::msg('write_failed'));
        } finally {
            fclose($in);
            fclose($out);
        }
    }

    private static function contentHash(string $gz): string
    {
        $in = gzopen($gz, 'rb');
        if (!$in) throw new RuntimeException(self::msg('unreadable'));
        $ctx = hash_init('sha256');
        while (!feof($in)) {
            $chunk = fread($in, 262144);
            if ($chunk === false) break;
            hash_update($ctx, $chunk);
        }
        fclose($in);
        return hash_final($ctx);
    }

    /** Un .gz cortado o alterado se lee "sin error": se compara su CRC y tamaño. */
    private static function assertGzipIntact(string $path): void
    {
        if (!function_exists('gzopen')) throw new RuntimeException(self::msg('no_zlib'));
        $fh = fopen($path, 'rb');
        if (!$fh || fseek($fh, -8, SEEK_END) !== 0) throw new RuntimeException(self::msg('corrupt'));
        $tail = fread($fh, 8);
        fclose($fh);
        $expected = unpack('Vcrc/Vsize', (string) $tail);

        $in = gzopen($path, 'rb');
        $ctx = hash_init('crc32b');
        $size = 0;
        while ($in && !feof($in)) {
            $chunk = @fread($in, 262144);
            if ($chunk === false || $chunk === '') break;
            hash_update($ctx, $chunk);
            $size += strlen($chunk);
        }
        if ($in) fclose($in);
        $crc = hexdec(hash_final($ctx));
        if (!$expected || $crc !== $expected['crc'] || ($size & 0xFFFFFFFF) !== $expected['size']) {
            throw new RuntimeException(self::msg('corrupt'));
        }
    }

    private static function isGzip(string $path): bool
    {
        $fh = fopen($path, 'rb');
        $magic = $fh ? fread($fh, 2) : '';
        if ($fh) fclose($fh);
        return $magic === "\x1f\x8b";
    }

    /**
     * Mira el contenido, no el nombre: un archivo renombrado sigue sirviendo.
     *
     * @return array{type:string,driver:string}
     */
    private static function detectFormat(string $path): array
    {
        $in = self::isGzip($path) ? gzopen($path, 'rb') : fopen($path, 'rb');
        $head = $in ? (string) fread($in, 4096) : '';
        if ($in) fclose($in);

        if (str_starts_with($head, "SQLite format 3\0")) return ['type' => 'sqlite-file', 'driver' => 'sqlite'];
        if (preg_match('/^-- driver: (sqlite|mysql)\s*$/m', $head, $m)) return ['type' => 'sql', 'driver' => $m[1]];
        if (preg_match('/^-- (?:MySQL|MariaDB) dump /m', $head)) return ['type' => 'sql', 'driver' => 'mysql'];
        throw new RuntimeException(self::msg('unknown_format'));
    }

    // ─── Archivos ─────────────────────────────────────────────────────

    /** @return string[] rutas de las copias, de la más nueva a la más vieja */
    private static function files(): array
    {
        $dir = self::dir();
        $out = [];
        foreach (@scandir($dir) ?: [] as $name) {
            // ExposureCheck deja aquí un archivo de prueba durante un momento.
            if (str_starts_with($name, 'imagina-probe-')) continue;
            if (preg_match(self::NAME_PATTERN, $name) && is_file("$dir/$name")) $out[] = "$dir/$name";
        }
        usort($out, fn($a, $b) => (filemtime($b) <=> filemtime($a)) ?: strcmp(basename($b), basename($a)));
        return $out;
    }

    private static function kind(string $name): string
    {
        if (str_starts_with($name, 'pre-update-')) return 'pre-update';
        if (str_starts_with($name, 'pre-restore-')) return 'pre-restore';
        if (str_starts_with($name, 'auto-')) return 'auto';
        return 'manual';
    }

    private static function tempPath(string $ext): string
    {
        return self::dir() . '/.tmp-' . bin2hex(random_bytes(6)) . ".$ext";
    }

    private static function removeSqliteFiles(string $path): void
    {
        foreach (['', '-wal', '-shm', '-journal'] as $suffix) {
            if (is_file($path . $suffix)) @unlink($path . $suffix);
        }
    }

    /** Restos de un proceso que murió a medias (p. ej. límite de tiempo de PHP). */
    private static function cleanStaleTemps(): void
    {
        foreach (@scandir(self::dir()) ?: [] as $name) {
            if (!str_starts_with($name, '.tmp-')) continue;
            $path = self::dir() . '/' . $name;
            if (time() - (int) @filemtime($path) > self::STALE_TEMP_SECONDS) @unlink($path);
        }
    }

    private static function assertFreeSpace(int $needed): void
    {
        $free = function_exists('disk_free_space') ? @disk_free_space(self::dir()) : false;
        // Copia sin comprimir + comprimida + margen.
        if ($free !== false && $free < $needed * 1.6 + 5 * 1048576) {
            throw new RuntimeException(self::msg('no_space'));
        }
    }

    /** Evita que dos copias o restauraciones corran a la vez. */
    private static function exclusive(callable $fn): mixed
    {
        $dir = self::dir();
        if (!is_writable($dir)) throw new RuntimeException(self::msg('dir_not_writable'));
        $lock = @fopen("$dir/.lock", 'c');
        if (!$lock) throw new RuntimeException(self::msg('dir_not_writable'));
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new RuntimeException(self::msg('busy'));
        }
        // Cerrar la pestaña no debe dejar el trabajo a medias.
        $abort = ignore_user_abort(true);
        try {
            return $fn();
        } finally {
            ignore_user_abort((bool) $abort);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public static function msg(string $key, array $params = []): string
    {
        return Translator::t("admin_api.backup.$key", $params);
    }
}
