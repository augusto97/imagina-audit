<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/BackupFixtures.php';

/** Copias y restauración sobre SQLite, comparando el hash de cada valor. */
final class BackupTest extends TestCase
{
    private string $work;
    private Database $db;

    protected function setUp(): void
    {
        $this->work = sys_get_temp_dir() . '/bk-' . bin2hex(random_bytes(4));
        mkdir($this->work . '/backups', 0755, true);
        putenv('DB_DRIVER=sqlite');
        putenv("DB_SQLITE_PATH={$this->work}/audit.db");
        putenv('BACKUP_RETENTION_COUNT=10');
        Database::reset();
        Backup::useDir($this->work . '/backups');
        Translator::reset();
        Translator::setLang('es');
        $this->db = Database::getInstance();
        $this->db->initSchema();
        BackupFixtures::seed($this->db);
    }

    protected function tearDown(): void
    {
        unset($this->db);
        Database::reset();
        Backup::useDir(null);
        Translator::reset();
        putenv('DB_DRIVER');
        putenv('DB_SQLITE_PATH');
        putenv('BACKUP_RETENTION_COUNT');
        BackupFixtures::removeDir($this->work);
    }

    #[Test]
    public function round_trip_restores_every_byte(): void
    {
        $before = BackupFixtures::fingerprint($this->db);
        $path = Backup::create($this->db);
        $this->assertFileExists($path);
        $this->assertStringEndsWith('-sqlite.db.gz', $path);
        $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));

        BackupFixtures::wreck($this->db);
        $this->assertNotEquals($before, BackupFixtures::fingerprint($this->db));

        $result = Backup::restore($this->db, $path);
        $this->assertSame($before, BackupFixtures::fingerprint($this->db));
        $this->assertSame('sqlite-file', $result['format']);
        $this->assertSame([], glob($this->work . '/backups/.tmp-*'), 'no quedan temporales');
    }

    #[Test]
    public function old_sql_gz_backup_is_restored_with_every_byte(): void
    {
        $before = BackupFixtures::fingerprint($this->db);
        $indexes = $this->indexes();
        $old = $this->work . '/backups/20260101-000000-sqlite.sql.gz';
        BackupFixtures::legacySqliteDump($this->db, $old);
        BackupFixtures::wreck($this->db);

        $result = Backup::restore($this->db, $old);

        $this->assertSame($before, BackupFixtures::fingerprint($this->db));
        $this->assertSame('sql', $result['format']);
        $this->assertGreaterThan(25, $result['statementsExecuted']);
        $this->assertSame($indexes, $this->indexes(), 'el formato antiguo no traía índices: hay que recrearlos');
    }

    #[Test]
    public function other_open_connections_see_the_restored_data(): void
    {
        $path = Backup::create($this->db);
        // Otro proceso PHP con el mismo archivo abierto antes de restaurar.
        $other = new PDO("sqlite:{$this->work}/audit.db");
        $other->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $other->query('SELECT COUNT(*) FROM audits')->fetchColumn();
        BackupFixtures::wreck($this->db);
        $this->assertSame(5, (int) $other->query('SELECT COUNT(*) FROM audits')->fetchColumn());

        Backup::restore($this->db, $path);

        $this->assertSame(25, (int) $other->query('SELECT COUNT(*) FROM audits')->fetchColumn());
        $other->exec("UPDATE settings SET value = 'desde otra conexión' WHERE `key` = 'company_name'");
        $this->assertSame('desde otra conexión', $this->db->scalar("SELECT value FROM settings WHERE `key` = 'company_name'"));
    }

    #[Test]
    public function restore_keeps_a_copy_of_the_previous_state(): void
    {
        $path = Backup::create($this->db);
        BackupFixtures::wreck($this->db);
        $wrecked = BackupFixtures::fingerprint($this->db);

        $result = Backup::restore($this->db, $path);
        $this->assertStringStartsWith('pre-restore-', $result['safetyBackup']);

        Backup::restore($this->db, Backup::dir() . '/' . $result['safetyBackup']);
        $this->assertSame($wrecked, BackupFixtures::fingerprint($this->db));
    }

    /** @return array<string, array{0: callable(string, string): void}> */
    public static function badFiles(): array
    {
        return [
            'gz cortado' => [function (string $good, string $bad): void {
                file_put_contents($bad, substr((string) file_get_contents($good), 0, -2000));
            }],
            'byte cambiado' => [function (string $good, string $bad): void {
                $c = (string) file_get_contents($good);
                $mid = intdiv(strlen($c), 2);
                $c[$mid] = chr(ord($c[$mid]) ^ 0xFF);
                file_put_contents($bad, $c);
            }],
            'base dañada dentro de un gz válido' => [function (string $good, string $bad): void {
                $c = (string) gzdecode((string) file_get_contents($good));
                file_put_contents($bad, gzencode(substr($c, 0, 8192) . str_repeat("\xAA", strlen($c) - 8192)));
            }],
            'no es una copia' => [function (string $good, string $bad): void {
                file_put_contents($bad, gzencode('hola'));
            }],
            'sql cortado a mitad de un literal' => [function (string $good, string $bad): void {
                file_put_contents($bad, gzencode("-- driver: sqlite\nCREATE TABLE audits (id TEXT);\nINSERT INTO `audits` (`id`) VALUES ('abc"));
            }],
            'sql sin las tablas de la aplicación' => [function (string $good, string $bad): void {
                file_put_contents($bad, gzencode("-- driver: sqlite\nCREATE TABLE otra (id TEXT);\n"));
            }],
            'sql con instrucciones ajenas' => [function (string $good, string $bad): void {
                file_put_contents($bad, gzencode("-- driver: sqlite\nATTACH DATABASE '/tmp/x.db' AS x;\n"));
            }],
            'copia de otro motor' => [function (string $good, string $bad): void {
                file_put_contents($bad, gzencode("-- driver: mysql\nCREATE TABLE `audits` (id INT);\n"));
            }],
        ];
    }

    #[Test]
    #[DataProvider('badFiles')]
    public function a_bad_file_never_touches_the_live_database(callable $make): void
    {
        $good = Backup::create($this->db);
        $bad = $this->work . '/backups/20260202-000000-sqlite.db.gz';
        $make($good, $bad);
        $before = BackupFixtures::fingerprint($this->db);

        try {
            Backup::restore($this->db, $bad);
            $this->fail('debía rechazar el archivo');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('admin_api.', $e->getMessage(), 'mensaje sin traducir');
        }

        $this->assertSame($before, BackupFixtures::fingerprint($this->db));
        $this->assertSame([], glob($this->work . '/backups/pre-restore-*'), 'no llegó a la fase de cambio');
        $this->assertSame([], glob($this->work . '/backups/.tmp-*'));
        $this->assertSame(1, (int) $this->db->scalar('PRAGMA foreign_keys'));
    }

    #[Test]
    public function running_out_of_space_during_the_swap_leaves_everything_as_it_was(): void
    {
        $path = Backup::create($this->db);
        BackupFixtures::wreck($this->db);
        $pdo = $this->db->getPdo();
        $pdo->exec('VACUUM');
        $before = BackupFixtures::fingerprint($this->db);

        // La base ya no puede crecer: el cambio falla con las tablas activas
        // borradas y a medio copiar, dentro de la transacción.
        $pages = (int) $this->db->scalar('PRAGMA page_count');
        $pdo->query("PRAGMA max_page_count = $pages")->fetchAll();
        try {
            Backup::restore($this->db, $path);
            $this->fail('debía fallar');
        } catch (PDOException $e) {
            $this->assertStringContainsString('full', $e->getMessage());
        }
        $this->assertSame($before, BackupFixtures::fingerprint($this->db));
        $this->assertSame(1, (int) $this->db->scalar('PRAGMA foreign_keys'));

        $pdo->query('PRAGMA max_page_count = 1000000')->fetchAll();
        Backup::restore($this->db, $path);
        $this->assertSame(25, (int) $this->db->scalar('SELECT COUNT(*) FROM audits'));
    }

    #[Test]
    public function an_older_schema_is_migrated_after_restoring(): void
    {
        $old = $this->work . '/backups/20250101-000000-sqlite.sql.gz';
        BackupFixtures::oldSchema($this->db, $this->work, 3);
        $this->db->execute("INSERT INTO audits (id, url, domain, result_json) VALUES ('viejo', 'https://v.test', 'v.test', 'x')");
        BackupFixtures::legacySqliteDump($this->db, $old);

        Backup::restore($this->db, $old);

        $this->assertContains('perf_runs', BackupFixtures::tables($this->db));
        $this->assertSame([], (new Migrator($this->db))->status()['pending']);
        $this->assertSame('v.test', $this->db->scalar("SELECT domain FROM audits WHERE id = 'viejo'"));
    }

    #[Test]
    public function copy_without_vacuum_into_is_equivalent(): void
    {
        $dest = $this->work . '/copy.db';
        SqliteBackup::dumpByCopy($this->db->getPdo(), $dest);
        $before = BackupFixtures::fingerprint($this->db);
        $indexes = $this->indexes();

        BackupFixtures::wreck($this->db);
        SqliteBackup::swapIn($this->db, $dest, fn() => null);
        $this->assertSame($before, BackupFixtures::fingerprint($this->db));
        $this->assertSame($indexes, $this->indexes());
    }

    #[Test]
    public function rotation_keeps_both_formats_listed_and_respects_other_kinds(): void
    {
        $dir = Backup::dir();
        $make = function (string $name, int $age) use ($dir): void {
            file_put_contents("$dir/$name", 'x');
            touch("$dir/$name", time() - $age);
        };
        for ($i = 1; $i <= 12; $i++) $make("2026010$i-000000-sqlite." . ($i % 2 ? 'sql.gz' : 'db.gz'), $i * 100);
        for ($i = 1; $i <= 5; $i++) $make("pre-restore-2026010$i-000000-sqlite.db.gz", $i * 1000);
        for ($i = 1; $i <= 7; $i++) $make("pre-update-v2.6.$i-to-v2.7.0-x.sql.gz", $i * 2000);
        $make('notas.txt', 1);

        Backup::rotate();

        $kinds = array_count_values(array_column(Backup::list(), 'kind'));
        $this->assertSame(10, $kinds['manual']);
        $this->assertSame(3, $kinds['pre-restore']);
        $this->assertSame(7, $kinds['pre-update'], 'esas las poda el actualizador');
        $names = array_column(Backup::list(), 'filename');
        $this->assertContains('20260101-000000-sqlite.sql.gz', $names);
        $this->assertContains('20260102-000000-sqlite.db.gz', $names);
        $this->assertFileExists("$dir/notas.txt");
    }

    #[Test]
    public function restoring_the_oldest_backup_does_not_rotate_it_away(): void
    {
        putenv('BACKUP_RETENTION_COUNT=2');
        $oldest = Backup::create($this->db);
        touch($oldest, time() - 9999);
        copy($oldest, Backup::dir() . '/20260301-000000-sqlite.db.gz');
        copy($oldest, Backup::dir() . '/20260302-000000-sqlite.db.gz');

        Backup::restore($this->db, $oldest);
        $this->assertFileExists($oldest);
    }

    #[Test]
    public function two_backups_in_the_same_second_do_not_overwrite_each_other(): void
    {
        $a = Backup::create($this->db);
        $b = Backup::create($this->db);
        $this->assertNotSame($a, $b);
        $this->assertCount(2, Backup::list());
    }

    #[Test]
    public function only_backup_files_can_be_read_or_deleted_by_name(): void
    {
        file_put_contents(Backup::dir() . '/.htaccess', 'x');
        foreach (['.htaccess', '../audit.db', '..', '', '.lock', 'nota.txt'] as $name) {
            $this->assertNull(Backup::resolve($name), $name);
            $this->assertFalse(Backup::delete($name), $name);
        }
        $this->assertFileExists($this->work . '/audit.db');
    }

    #[Test]
    public function a_second_operation_at_the_same_time_is_refused(): void
    {
        $lock = fopen(Backup::dir() . '/.lock', 'c');
        flock($lock, LOCK_EX);
        try {
            Backup::create($this->db);
            $this->fail('debía rechazarse');
        } catch (RuntimeException $e) {
            $this->assertSame(Backup::msg('busy'), $e->getMessage());
        }
        flock($lock, LOCK_UN);
        $this->assertFileExists(Backup::create($this->db));
    }

    /** @return string[] */
    private function indexes(): array
    {
        return array_column($this->db->query("SELECT name FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL ORDER BY name"), 'name');
    }
}
