<?php
/**
 * Cron job: backup automático de la base de datos.
 *
 * Configurar en cPanel (o crontab) para correr una vez al día:
 *
 *   0 3 * * * php /path/to/backend/cron/backup.php
 *
 * El script:
 *   1. Crea un backup con `Backup::create()`, que lo verifica al terminar.
 *   2. Rota: mantiene solo los últimos BACKUP_RETENTION_COUNT archivos.
 *   3. Loguea el resultado en backend/logs/backup.log.
 *
 * SQLite: copia completa del archivo de la base (.db.gz). MySQL: volcado SQL
 * (.sql.gz) con mysqldump si el hosting lo permite, o con PHP si no.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "CLI-only.\n";
    exit(1);
}

require_once dirname(__DIR__) . '/config/env.php';
spl_autoload_register(function (string $class) {
    $paths = [dirname(__DIR__) . '/lib/' . $class . '.php', dirname(__DIR__) . '/lib/db/' . $class . '.php'];
    foreach ($paths as $p) { if (file_exists($p)) { require_once $p; return; } }
});

try {
    $db = Database::getInstance();
    $path = Backup::create($db);
    CronHealth::markRun('backup', null, basename($path)); // así no la repite el cron de la cola
    $sizeMb = round(filesize($path) / 1024 / 1024, 2);
    $line = sprintf('[%s] OK driver=%s file=%s size=%sMB', date('c'), $db->driver(), basename($path), $sizeMb);
    Logger::info($line);
    echo $line . PHP_EOL;
} catch (Throwable $e) {
    $line = sprintf('[%s] FAILED — %s', date('c'), $e->getMessage());
    if (class_exists('Logger') && method_exists('Logger', 'error')) Logger::error($line);
    fwrite(STDERR, $line . PHP_EOL);
    exit(2);
}
