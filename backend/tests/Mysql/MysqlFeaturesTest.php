<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/BackupFixtures.php';
require_once __DIR__ . '/../Support/FeatureCases.php';
require_once __DIR__ . '/../Support/PasswordResetCases.php';
require_once __DIR__ . '/../Support/RobustnessCases.php';
require_once __DIR__ . '/../Support/MysqlTestDb.php';

/** Los mismos casos que FeaturesTest, contra un MySQL/MariaDB real. */
final class MysqlFeaturesTest extends TestCase
{
    use FeatureCases;
    use PasswordResetCases;
    use RobustnessCases;

    protected function setUp(): void
    {
        $this->db = MysqlTestDb::fresh($this);
        $this->prepare();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        unset($this->db);
        MysqlTestDb::release();
    }
}
