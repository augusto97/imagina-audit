<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/BackupFixtures.php';
require_once __DIR__ . '/../Support/LeadPrivacyCases.php';
require_once __DIR__ . '/../Support/MysqlTestDb.php';

/** Los mismos casos que LeadPrivacyTest, contra un MySQL/MariaDB real. */
final class MysqlLeadPrivacyTest extends TestCase
{
    use LeadPrivacyCases;

    protected function setUp(): void
    {
        $this->db = MysqlTestDb::fresh($this);
        Scoring::resetConfig();
        Translator::reset();
        Translator::setLang('es');
    }

    protected function tearDown(): void
    {
        unset($this->db);
        MysqlTestDb::release();
        Scoring::resetConfig();
        Translator::reset();
    }
}
