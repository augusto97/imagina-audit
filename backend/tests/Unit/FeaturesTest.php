<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/BackupFixtures.php';
require_once __DIR__ . '/../Support/FeatureCases.php';
require_once __DIR__ . '/../Support/PasswordResetCases.php';
require_once __DIR__ . '/../Support/RobustnessCases.php';

/** Avisos, vigilancia, sitio completo y propuestas sobre SQLite. */
final class FeaturesTest extends TestCase
{
    use FeatureCases;
    use PasswordResetCases;
    use RobustnessCases;

    private string $work;

    protected function setUp(): void
    {
        $this->work = sys_get_temp_dir() . '/ft-' . bin2hex(random_bytes(4));
        mkdir($this->work);
        putenv('DB_DRIVER=sqlite');
        putenv("DB_SQLITE_PATH={$this->work}/audit.db");
        Database::reset();
        $this->db = Database::getInstance();
        $this->db->initSchema();
        $this->prepare();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        unset($this->db);
        Database::reset();
        putenv('DB_DRIVER');
        putenv('DB_SQLITE_PATH');
        BackupFixtures::removeDir($this->work);
    }
}
