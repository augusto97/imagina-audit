<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/BackupFixtures.php';
require_once __DIR__ . '/../Support/LeadPrivacyCases.php';

/** Contactos, permisos, límites y cola sobre SQLite. */
final class LeadPrivacyTest extends TestCase
{
    use LeadPrivacyCases;

    private string $work;

    protected function setUp(): void
    {
        $this->work = sys_get_temp_dir() . '/lp-' . bin2hex(random_bytes(4));
        mkdir($this->work);
        putenv('DB_DRIVER=sqlite');
        putenv("DB_SQLITE_PATH={$this->work}/audit.db");
        Database::reset();
        Scoring::resetConfig();
        Translator::reset();
        Translator::setLang('es');
        $this->db = Database::getInstance();
        $this->db->initSchema();
    }

    protected function tearDown(): void
    {
        unset($this->db);
        Database::reset();
        Scoring::resetConfig();
        Translator::reset();
        putenv('DB_DRIVER');
        putenv('DB_SQLITE_PATH');
        BackupFixtures::removeDir($this->work);
    }
}
