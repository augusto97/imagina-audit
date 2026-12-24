<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Test;

require_once __DIR__ . '/../Support/BackupFixtures.php';
require_once __DIR__ . '/../Support/MysqlTestDb.php';

/** Cortes de conexión y migraciones a medias, que en SQLite no existen. */
final class MysqlConnectionTest extends TestCase
{
    private Database $db;
    private string $dir;

    protected function setUp(): void
    {
        $this->db = MysqlTestDb::fresh($this);
        $this->dir = sys_get_temp_dir() . '/mig-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (['mig_a', 'mig_b'] as $t) $this->db->execute("DROP TABLE IF EXISTS $t");
        BackupFixtures::removeDir($this->dir);
        unset($this->db);
        MysqlTestDb::release();
    }

    private function dropConnection(): void
    {
        $id = (int) $this->db->scalar('SELECT CONNECTION_ID()');
        $other = new PDO(sprintf('mysql:host=%s;port=%s', env('DB_HOST'), env('DB_PORT')), (string) env('DB_USER'), (string) env('DB_PASSWORD', ''));
        $other->exec("KILL $id");
        usleep(100000);
    }

    #[Test]
    public function a_connection_closed_by_the_server_is_opened_again(): void
    {
        $this->dropConnection();
        $this->assertSame(1, (int) $this->db->scalar('SELECT 1'));
        // MariaDB avisa de un KILL igual que de una conexión inactiva: 2006.
        $this->dropConnection();
        try {
            $this->db->setting('company_name', 'Tras el corte');
        } catch (PDOException $e) {
            // Con 2013 no se sabe si se guardó: se avisa en vez de repetir.
            $this->assertSame(2013, $e->errorInfo[1]);
            $this->db->setting('company_name', 'Tras el corte');
        }
        $this->assertSame('Tras el corte', $this->db->scalar("SELECT value FROM settings WHERE `key` = 'company_name'"));
    }

    #[Test]
    public function a_transaction_cut_halfway_is_not_continued(): void
    {
        try {
            $this->db->transaction(function (Database $db) {
                $db->setting('company_name', 'A medias');
                $this->dropConnection();
                $db->setting('company_url', 'https://a-medias.test');
            });
            $this->fail('no puede darse por buena');
        } catch (PDOException $e) {
            $this->assertContains($e->errorInfo[1] ?? null, [2006, 2013]);
        }
        Database::reset();
        $this->db = Database::getInstance();
        $this->assertNotSame('A medias', $this->db->scalar("SELECT value FROM settings WHERE `key` = 'company_name'"));
    }

    #[Test]
    public function a_migration_cut_halfway_continues_where_it_was(): void
    {
        $file = $this->dir . '/9001_prueba.sql';
        file_put_contents($file, "CREATE TABLE mig_a (id {{AUTO_PK}}, a INT){{TABLE_OPTIONS}};\nALTER TABLE mig_a ADD COLUMN b INT;\nCREATE INDEX idx_mig_a ON mig_a(b);\nALTER TABLE no_existe ADD COLUMN c INT;\nCREATE TABLE mig_b (id {{AUTO_PK}}){{TABLE_OPTIONS}};");
        try {
            (new Migrator($this->db, $this->dir))->up();
            $this->fail('la cuarta orden falla');
        } catch (PDOException $e) {
            $this->assertSame(1146, $e->errorInfo[1]);
        }
        file_put_contents($file, str_replace('ALTER TABLE no_existe ADD COLUMN c INT;', 'ALTER TABLE mig_a ADD COLUMN c INT;', (string) file_get_contents($file)));
        $this->assertSame(['9001_prueba'], (new Migrator($this->db, $this->dir))->up());
        $this->assertSame([], (new Migrator($this->db, $this->dir))->up());
        $this->db->execute('INSERT INTO mig_a (a, b, c) VALUES (1, 2, 3)');
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM mig_b'));
    }
}
