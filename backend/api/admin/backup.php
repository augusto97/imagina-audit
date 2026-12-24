<?php
/**
 * Endpoints admin de backup.
 *
 *   GET                    → lista backups + estado del driver
 *   POST { action: 'create' } → genera un backup nuevo
 *   POST { action: 'restore', filename } → aplica un backup
 *   POST { action: 'delete', filename } → borra un backup
 *   GET ?download=filename → descarga el archivo
 *
 * El restore es destructivo — el front pide confirmación + escribe la
 * advertencia en la UI antes de mandarlo.
 */
require_once dirname(__DIR__) . '/bootstrap.php';
Auth::requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
$db = Database::getInstance();

if ($method === 'GET' && isset($_GET['download'])) {
    $path = Backup::resolve((string) $_GET['download']);
    if ($path === null) Response::error(Translator::t('admin_api.backup.not_found'), 404);
    $type = match (true) {
        str_ends_with($path, '.gz') => 'application/gzip',
        str_ends_with($path, '.db') => 'application/vnd.sqlite3',
        default => 'application/sql',
    };
    // La descarga puede tardar: no retener el bloqueo de sesión ni la memoria.
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: ' . $type);
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: no-store');
    readfile($path);
    exit;
}

if ($method === 'GET') {
    Response::success([
        'driver' => $db->driver(),
        'backups' => Backup::list(),
        'retention' => function_exists('env') ? (int) env('BACKUP_RETENTION_COUNT', '10') : 10,
        'autoDays' => Housekeeping::backupDays(),
        'autoKeep' => Backup::AUTO_KEEP,
        'cronOk' => (strtotime((string) (CronHealth::getLastRun('drain-queue')['at'] ?? '')) ?: 0) > time() - 7200,
    ]);
}

if ($method !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

$body = Response::getJsonBody();
$action = $body['action'] ?? '';

// Crear o restaurar puede tardar minutos: soltar la sesión para que el resto
// del panel siga respondiendo.
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

if ($action === 'schedule') {
    $days = (int) ($body['days'] ?? -1);
    if (!in_array($days, [0, 1, 7], true)) Response::error(Translator::t('admin_api.common.unknown_action'), 400);
    $db->setting('backup_auto_days', (string) $days);
    Response::success(['autoDays' => $days]);
}

if ($action === 'create') {
    set_time_limit(600);
    try {
        $path = Backup::create($db);
        Logger::info('Backup created: ' . basename($path));
        Response::success([
            'ok' => true,
            'filename' => basename($path),
            'sizeBytes' => filesize($path),
        ]);
    } catch (Throwable $e) {
        Logger::error('Backup creation failed: ' . $e->getMessage());
        Response::error(Translator::t('admin_api.backup.create_failed', ['reason' => $e->getMessage()]), 500);
    }
}

if ($action === 'restore') {
    $path = Backup::resolve((string) ($body['filename'] ?? ''));
    if ($path === null) Response::error(Translator::t('admin_api.backup.not_found'), 404);

    set_time_limit(0);
    $startedAt = date('Y-m-d H:i:s');
    try {
        $result = Backup::restore($db, $path);
        // La copia puede traer otra contraseña: quien restaura no pierde su sesión.
        Auth::keepSession();
        session_write_close();
        try {
            QueueManager::dropJobsBefore($startedAt);
        } catch (Throwable $e) {
            // Un respaldo antiguo puede no tener la cola: no es un fallo.
            Logger::warning('Tras restaurar no se pudo limpiar la cola: ' . $e->getMessage());
        }
        Logger::info(sprintf(
            'Backup restored: %s (tables=%d rows=%d, previous state in %s)',
            basename($path), $result['tables'], $result['rows'], $result['safetyBackup']
        ));
        Response::success(['ok' => true, ...$result]);
    } catch (Throwable $e) {
        Logger::error('Restore failed: ' . $e->getMessage());
        Response::error(Translator::t('admin_api.backup.restore_failed', ['reason' => $e->getMessage()]), 500);
    }
}

if ($action === 'delete') {
    if (Backup::delete((string) ($body['filename'] ?? ''))) {
        Response::success(['ok' => true]);
    }
    Response::error(Translator::t('admin_api.backup.not_found'), 404);
}

Response::error(Translator::t('admin_api.common.unknown_action'), 400);
