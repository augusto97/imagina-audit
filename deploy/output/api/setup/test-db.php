<?php
/**
 * POST /api/setup/test-db — Prueba conexión DB sin guardar.
 *
 * Body JSON: { driver: 'mysql'|'sqlite', host?, port?, name?, user?, password?, sqlitePath? }
 *
 * Crea una conexión PDO ad-hoc con los parámetros recibidos. Si funciona,
 * retorna OK + versión del servidor. Si falla, retorna el error de cara
 * al admin (saneado para no filtrar passwords, etc.).
 *
 * Solo accesible mientras `data/.installed` NO exista. Una vez instalada
 * la app, este endpoint devuelve 403 — el admin debe usar el panel
 * normal para reconfigurar credenciales (P7.6 hardening).
 */
require_once dirname(__DIR__) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

$body = Response::getJsonBody();
// Sin este corte sería un escáner de puertos interno abierto a cualquiera.
SetupGuard::requireOpen($body);
$driver = strtolower((string) ($body['driver'] ?? ''));

if (!in_array($driver, ['mysql', 'sqlite'], true)) {
    Response::error(Translator::t('setup.driver'), 400);
}

try {
    if ($driver === 'sqlite') {
        $path = trim((string) ($body['sqlitePath'] ?? ''));
        // Sin ruta elegida se prueba en memoria: el archivo lo crea la instalación.
        if ($path === '') {
            if (!is_writable(dirname(Database::newSqlitePath(dirname(__DIR__, 2)), 2))) {
                Response::error(Translator::t('setup.sqlite_dir', ['dir' => 'imagina_audit_data']), 400);
            }
            $path = ':memory:';
        } elseif (!Database::prepareSqliteDir($path)) {
            Response::error(Translator::t('setup.sqlite_dir', ['dir' => dirname($path)]), 400);
        }
        $pdo = new PDO("sqlite:$path", null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $version = $pdo->query('SELECT sqlite_version()')->fetchColumn();
        Response::success([
            'ok' => true,
            'driver' => 'sqlite',
            'version' => 'SQLite ' . $version,
            'path' => $path,
        ]);
    } else {
        $host = (string) ($body['host'] ?? 'localhost');
        $port = (string) ($body['port'] ?? '3306');
        $name = (string) ($body['name'] ?? '');
        $user = (string) ($body['user'] ?? '');
        $pass = (string) ($body['password'] ?? '');
        $charset = (string) ($body['charset'] ?? 'utf8mb4');
        if ($name === '' || $user === '') {
            Response::error(Translator::t('setup.mysql_required'), 400);
        }
        $dsn = Database::mysqlDsn(compact('host', 'port', 'name', 'charset'));
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $version = $pdo->query('SELECT VERSION()')->fetchColumn();
        Response::success([
            'ok' => true,
            'driver' => 'mysql',
            'version' => 'MySQL/MariaDB ' . $version,
            'host' => $host,
            'database' => $name,
        ]);
    }
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage(), 400);
} catch (PDOException $e) {
    // Mensaje user-friendly que no filtra credenciales.
    $msg = $e->getMessage();
    // Quitar el "SQLSTATE[HY000] [1045]" prefix
    $msg = preg_replace('/^SQLSTATE\[\w+\](?:\s*\[\d+\])?\s*/', '', $msg) ?? $msg;
    Response::error(Translator::t('setup.connection', ['details' => $msg]), 400);
}
