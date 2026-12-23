<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Datos de conexión escritos en un formulario. */
final class DbSettingsTest extends TestCase
{
    #[Test]
    public function builds_the_dsn_of_real_installations(): void
    {
        $this->assertSame('mysql:host=localhost;port=3306;dbname=cuenta_audit;charset=utf8mb4', Database::mysqlDsn(['name' => 'cuenta_audit']));
        $this->assertSame('mysql:host=db-1.host.test;port=3307;dbname=a-b;charset=utf8', Database::mysqlDsn(['host' => ' db-1.host.test ', 'port' => 3307, 'name' => 'a-b', 'charset' => 'utf8']));
        $this->assertStringContainsString('host=::1;', Database::mysqlDsn(['host' => '::1', 'name' => 'x']));
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function injections(): array
    {
        return [
            'socket en el nombre' => [['name' => 'x;unix_socket=/tmp/otro.sock']],
            'host doble' => [['host' => 'a;host=b', 'name' => 'x']],
            'puerto con texto' => [['port' => '3306;dbname=mysql', 'name' => 'x']],
            'puerto fuera de rango' => [['port' => '70000', 'name' => 'x']],
            'juego de caracteres' => [['charset' => 'utf8mb4;x=1', 'name' => 'x']],
            'sin nombre' => [['host' => 'a']],
            'lista en vez de texto' => [['name' => ['x']]],
        ];
    }

    /** @param array<string, mixed> $cfg */
    #[Test]
    #[DataProvider('injections')]
    public function rejects_anything_that_would_add_connection_options(array $cfg): void
    {
        $this->expectException(InvalidArgumentException::class);
        Database::mysqlDsn($cfg);
    }
}
