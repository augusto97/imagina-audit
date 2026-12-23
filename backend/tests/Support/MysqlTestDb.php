<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Base MySQL/MariaDB para las pruebas de integración.
 *
 * Se configura con TEST_DB_HOST, TEST_DB_PORT, TEST_DB_NAME, TEST_DB_USER y
 * TEST_DB_PASSWORD. Sin ellas las pruebas se omiten. Como VACÍAN la base, el
 * nombre tiene que contener "test".
 */
final class MysqlTestDb
{
    public static function fresh(TestCase $test): Database
    {
        $name = (string) getenv('TEST_DB_NAME');
        if ($name === '') $test->markTestSkipped('Sin TEST_DB_NAME: no hay MySQL para probar.');
        if (!str_contains($name, 'test')) throw new RuntimeException('TEST_DB_NAME debe contener "test": estas pruebas borran la base.');

        putenv('DB_DRIVER=mysql');
        foreach (['HOST' => '127.0.0.1', 'PORT' => '3306', 'NAME' => '', 'USER' => 'root', 'PASSWORD' => ''] as $k => $default) {
            $value = getenv("TEST_DB_$k");
            putenv("DB_$k=" . ($value === false ? $default : $value));
        }
        Database::reset();
        $db = Database::getInstance();
        $db->execute('SET FOREIGN_KEY_CHECKS = 0');
        foreach (BackupFixtures::tables($db) as $t) $db->execute("DROP TABLE `$t`");
        $db->execute('SET FOREIGN_KEY_CHECKS = 1');
        $db->initSchema();
        return $db;
    }

    public static function release(): void
    {
        Database::reset();
        foreach (['DB_DRIVER', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $k) putenv($k);
    }
}
