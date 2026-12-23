<?php
declare(strict_types=1);

/**
 * Datos y volcados "antiguos" compartidos por las pruebas de copias.
 *
 * Los volcadores legacy reproducen exactamente lo que escribía Backup hasta la
 * v2.7.1: hay instalaciones con esos archivos y tienen que poder restaurarse.
 */
final class BackupFixtures
{
    /** Informes binarios con todos los bytes que rompían el formato anterior. */
    public static function seed(Database $db): void
    {
        mt_srand(7);
        for ($i = 1; $i <= 25; $i++) {
            $payload = ['id' => "a$i", 'texto' => "O'Higgins ñ 🚀; \n-- no es comentario\n", 'ruido' => []];
            for ($k = 0; $k < 400; $k++) $payload['ruido'][] = mt_rand();
            $blob = JsonStore::encode($payload);
            // Secuencias que partían las sentencias: `;` + salto, `--` a inicio
            // de línea, comillas, barra invertida y NUL dentro del literal.
            $evil = $blob . "';\n--x\n/* \\' \"`#\0;\r\n" . chr($i) . ';';
            $db->execute(
                'INSERT INTO audits (id, url, domain, lead_name, lead_email, global_score, result_json, waterfall_json, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    "00000000-0000-4000-8000-" . str_pad((string) $i, 12, '0', STR_PAD_LEFT),
                    "https://sitio$i.test/", "sitio$i.test",
                    $i % 2 ? "D'Artagnan \\ ;\n-- fin" : null, "p$i@sitio.test", $i,
                    $evil, $i % 3 ? $blob : null, '2026-01-0' . ($i % 9 + 1) . ' 10:00:00',
                ]
            );
        }
        $db->setting('company_name', "Ñandú; 'S.A.'\n-- x");
        $db->execute('INSERT INTO plans (id, name) VALUES (?, ?)', [3, 'Pro']);
        $db->execute('INSERT INTO users (id, email, password_hash, plan_id) VALUES (?, ?, ?, ?)', [9, 'u@x.test', 'h', 3]);
        $db->execute('INSERT INTO projects (id, user_id, name, url, domain) VALUES (?, ?, ?, ?, ?)', [4, 9, 'P', 'https://p.test', 'p.test']);
    }

    /**
     * Huella de TODAS las tablas: cada valor con su hash y su longitud, así un
     * solo byte cambiado en un informe hace fallar la comparación.
     *
     * @return array<string, array<int, string>>
     */
    public static function fingerprint(Database $db): array
    {
        $out = [];
        foreach (self::tables($db) as $t) {
            $rows = [];
            foreach ($db->query("SELECT * FROM `$t`") as $row) {
                ksort($row);
                $rows[] = implode('|', array_map(
                    fn($k, $v) => $k . '=' . ($v === null ? 'NULL' : strlen((string) $v) . ':' . hash('sha256', (string) $v)),
                    array_keys($row), $row
                ));
            }
            sort($rows);
            $out[$t] = $rows;
        }
        ksort($out);
        return $out;
    }

    /** @return string[] */
    public static function tables(Database $db): array
    {
        $sql = $db->driver() === 'mysql'
            ? 'SELECT TABLE_NAME AS n FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY 1'
            : "SELECT name AS n FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY 1";
        return array_map(fn($r) => (string) $r['n'], $db->query($sql));
    }

    /** Volcado SQLite tal como lo escribía la v2.7.1. */
    public static function legacySqliteDump(Database $db, string $gzPath): void
    {
        $f = gzopen($gzPath, 'wb6');
        gzwrite($f, "-- Imagina Audit backup\n-- driver: sqlite\n-- created: " . date('c') . "\n\n");
        $tables = $db->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
        foreach ($tables as $tbl) {
            $name = $tbl['name'];
            gzwrite($f, "-- ─── $name ───\nDROP TABLE IF EXISTS `$name`;\n{$tbl['sql']};\n");
            foreach ($db->query("SELECT * FROM `$name`") as $row) {
                $vals = array_map(fn($v) => $v === null ? 'NULL' : "'" . str_replace("'", "''", (string) $v) . "'", array_values($row));
                gzwrite($f, "INSERT INTO `$name` (`" . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', $vals) . ");\n");
            }
            gzwrite($f, "\n");
        }
        gzclose($f);
    }

    /** Volcado MySQL en PHP tal como lo escribía la v2.7.1 (sin mysqldump). */
    public static function legacyMysqlDump(Database $db, string $gzPath): void
    {
        $f = gzopen($gzPath, 'wb6');
        gzwrite($f, "-- Imagina Audit backup\n-- driver: mysql\n-- created: " . date('c') . "\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
        foreach (self::tables($db) as $name) {
            $create = $db->queryOne("SHOW CREATE TABLE `$name`")['Create Table'];
            gzwrite($f, "DROP TABLE IF EXISTS `$name`;\n$create;\n");
            foreach ($db->query("SELECT * FROM `$name`") as $r) {
                $vals = array_map(fn($v) => $v === null ? 'NULL' : "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], (string) $v) . "'", array_values($r));
                gzwrite($f, "INSERT INTO `$name` (`" . implode('`,`', array_keys($r)) . '`) VALUES (' . implode(',', $vals) . ");\n");
            }
            gzwrite($f, "\n");
        }
        gzwrite($f, "SET FOREIGN_KEY_CHECKS = 1;\n");
        gzclose($f);
    }

    /**
     * Deja la base vacía con el esquema de una versión anterior: solo las
     * migraciones hasta $upTo.
     */
    public static function oldSchema(Database $db, string $work, int $upTo): void
    {
        $db->getPdo()->exec($db->driver() === 'mysql' ? 'SET FOREIGN_KEY_CHECKS = 0' : 'PRAGMA foreign_keys = OFF');
        foreach (self::tables($db) as $t) $db->execute("DROP TABLE `$t`");
        $db->getPdo()->exec($db->driver() === 'mysql' ? 'SET FOREIGN_KEY_CHECKS = 1' : 'PRAGMA foreign_keys = ON');
        mkdir("$work/migraciones");
        foreach (glob(dirname(__DIR__, 2) . '/database/migrations/*.sql') ?: [] as $f) {
            if ((int) basename($f) <= $upTo) copy($f, "$work/migraciones/" . basename($f));
        }
        (new Migrator($db, "$work/migraciones"))->up();
    }

    /** Estropea la base activa para comprobar que la restauración la repone. */
    public static function wreck(Database $db): void
    {
        $db->execute('DELETE FROM audits WHERE global_score > 5');
        $db->execute("UPDATE audits SET result_json = 'roto', lead_email = 'otro@x.test'");
        $db->execute('DELETE FROM users');
        $db->setting('company_name', 'Cambiado');
    }

    public static function removeDir(string $dir): void
    {
        foreach (@scandir($dir) ?: [] as $n) {
            if ($n === '.' || $n === '..') continue;
            is_dir("$dir/$n") ? self::removeDir("$dir/$n") : @unlink("$dir/$n");
        }
        @rmdir($dir);
    }
}
