<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/BackupFixtures.php';
require_once __DIR__ . '/../Support/MysqlTestDb.php';

/** Copias y restauración contra un MySQL/MariaDB real. */
final class MysqlBackupTest extends TestCase
{
    private string $work;
    private string $path;
    private Database $db;

    protected function setUp(): void
    {
        $this->db = MysqlTestDb::fresh($this);
        $this->path = (string) getenv('PATH');
        $this->work = sys_get_temp_dir() . '/mbk-' . bin2hex(random_bytes(4));
        mkdir($this->work, 0755, true);
        Backup::useDir($this->work);
        Translator::reset();
        Translator::setLang('es');
        BackupFixtures::seed($this->db);
    }

    protected function tearDown(): void
    {
        if (!isset($this->work)) return; // prueba omitida: no llegó a prepararse
        putenv('PATH=' . $this->path);
        unset($this->db);
        MysqlTestDb::release();
        Backup::useDir(null);
        Translator::reset();
        BackupFixtures::removeDir($this->work);
    }

    /** @return array<string, array{0: bool}> */
    public static function dumpers(): array
    {
        return ['con mysqldump' => [true], 'sin mysqldump' => [false]];
    }

    #[Test]
    #[DataProvider('dumpers')]
    public function round_trip_restores_every_byte_and_the_schema(bool $native): void
    {
        if (!$native) putenv('PATH=/sin-programas');
        $before = BackupFixtures::fingerprint($this->db);
        $schema = $this->schema();

        $path = Backup::create($this->db);
        $this->assertStringEndsWith('-mysql.sql.gz', $path);
        $head = substr((string) gzdecode((string) file_get_contents($path)), 0, 300);
        $this->assertSame($native, str_contains($head, ' dump '), 'usó el volcador equivocado: ' . $head);

        BackupFixtures::wreck($this->db);
        $this->assertNotEquals($before, BackupFixtures::fingerprint($this->db));
        $result = Backup::restore($this->db, $path);

        $this->assertSame($before, BackupFixtures::fingerprint($this->db));
        $this->assertSame($schema, $this->schema());
        $this->assertStringStartsWith('pre-restore-', $result['safetyBackup']);
        // Las claves foráneas siguen funcionando: borrar el usuario borra su proyecto.
        $this->db->execute('DELETE FROM users WHERE id = 9');
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM projects'));
    }

    #[Test]
    public function backups_written_by_older_versions_are_restored(): void
    {
        $before = BackupFixtures::fingerprint($this->db);
        $old = $this->work . '/20260101-000000-mysql.sql.gz';
        BackupFixtures::legacyMysqlDump($this->db, $old);
        BackupFixtures::wreck($this->db);

        Backup::restore($this->db, $old);
        $this->assertSame($before, BackupFixtures::fingerprint($this->db));
    }

    #[Test]
    public function a_password_warning_inside_an_old_dump_is_ignored(): void
    {
        $before = BackupFixtures::fingerprint($this->db);
        $sql = (string) gzdecode((string) file_get_contents(Backup::create($this->db)));
        $old = $this->work . '/20260101-000000-mysql.sql.gz';
        file_put_contents($old, gzencode("mysqldump: [Warning] Using a password on the command line interface can be insecure.\n" . $sql));
        BackupFixtures::wreck($this->db);

        Backup::restore($this->db, $old);
        $this->assertSame($before, BackupFixtures::fingerprint($this->db));
    }

    /** @return array<string, array{0: callable(string): string}> */
    public static function badDumps(): array
    {
        return [
            'cortado' => [fn(string $sql) => substr($sql, 0, intdiv(strlen($sql), 2))],
            'sin marca de cierre' => [fn(string $sql) => (string) preg_replace('/-- Dump completed.*$/m', '', $sql)],
            'valor que no cabe' => [fn(string $sql) => (string) preg_replace("/INSERT INTO `plans`/", "INSERT INTO `plans` (`no_existe`) VALUES (1);\nINSERT INTO `plans`", $sql, 1)],
            'instrucción ajena' => [fn(string $sql) => str_replace('-- Dump completed', "DELETE FROM settings;\n-- Dump completed", $sql)],
        ];
    }

    #[Test]
    #[DataProvider('badDumps')]
    public function a_bad_dump_never_touches_the_live_tables(callable $break): void
    {
        $sql = (string) gzdecode((string) file_get_contents(Backup::create($this->db)));
        $bad = $this->work . '/20260202-000000-mysql.sql.gz';
        file_put_contents($bad, gzencode($break($sql)));
        $before = BackupFixtures::fingerprint($this->db);

        $failed = false;
        try { Backup::restore($this->db, $bad); } catch (RuntimeException $e) { $failed = true; }

        $this->assertTrue($failed, 'debía rechazar el archivo');
        $this->assertSame($before, BackupFixtures::fingerprint($this->db), 'incluye que no queden tablas zz_*');
        $this->assertSame(1, (int) $this->db->scalar('SELECT @@foreign_key_checks'));
        $this->assertStringContainsString('STRICT_ALL_TABLES', (string) $this->db->scalar('SELECT @@sql_mode'));
    }

    #[Test]
    public function tables_from_other_programs_are_not_copied_nor_touched(): void
    {
        $this->db->execute('CREATE TABLE wp_posts (id INT PRIMARY KEY, t VARCHAR(20))');
        $this->db->execute("INSERT INTO wp_posts VALUES (1, 'antes')");
        $path = Backup::create($this->db);
        $this->assertStringNotContainsString('wp_posts', (string) gzdecode((string) file_get_contents($path)));

        $this->db->execute("UPDATE wp_posts SET t = 'después'");
        Backup::restore($this->db, $path);
        $this->assertSame('después', $this->db->scalar('SELECT t FROM wp_posts'));
    }

    #[Test]
    public function an_older_schema_is_migrated_after_restoring(): void
    {
        BackupFixtures::oldSchema($this->db, $this->work, 3);
        $this->db->execute("INSERT INTO audits (id, url, domain, result_json) VALUES ('viejo', 'https://v.test', 'v.test', 'x')");
        $path = Backup::create($this->db);
        $this->db->initSchema();

        Backup::restore($this->db, $path);
        $this->assertSame('v.test', $this->db->scalar("SELECT domain FROM audits WHERE id = 'viejo'"));
        $this->assertContains('perf_runs', BackupFixtures::tables($this->db));
        $this->assertSame([], (new Migrator($this->db))->status()['pending']);
    }

    /** Definición de cada tabla sin el contador ni el orden de las claves. */
    private function schema(): array
    {
        $out = [];
        foreach (BackupFixtures::tables($this->db) as $t) {
            $lines = explode("\n", (string) $this->db->queryOne("SHOW CREATE TABLE `$t`")['Create Table']);
            // MySQL 8 a veces escribe el juego de caracteres de la columna aunque
            // sea el de la tabla: no es una diferencia.
            $lines = array_map(fn($l) => rtrim((string) preg_replace('/ AUTO_INCREMENT=\d+| CHARACTER SET utf8mb4/', '', $l), ','), $lines);
            sort($lines);
            $out[$t] = $lines;
        }
        return $out;
    }
}
