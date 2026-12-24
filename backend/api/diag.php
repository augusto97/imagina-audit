<?php
/**
 * GET /api/diag.php — Diagnóstico público del sistema.
 *
 * NO requiere autenticación a propósito — si el admin no puede loguearse
 * porque algo está mal, necesita este endpoint para ver qué está roto.
 *
 * Sin sesión de admin solo dice qué está bien y qué falla: ni versiones, ni
 * rutas, ni estado de los cron, y con un límite de consultas. Nunca expone
 * datos de leads, contenido de audits ni tokens.
 */
// Diag debe responder SIEMPRE. Errores los reportamos en el JSON, no como 500.
require_once __DIR__ . '/bootstrap.php';

$isAdmin = false;
try {
    $isAdmin = Auth::checkAuth();
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
} catch (Throwable $e) {}
try {
    $allowed = $isAdmin || RateLimiter::allow('diag', RateLimiter::ip(), 30);
} catch (Throwable $e) {
    $allowed = true; // sin base de datos es justo cuando más falta hace
}
if (!$allowed) Response::error(Translator::t('api.audit.rate_limit'), 429);

$checks = [];

if (!function_exists('addCheck')) {
    function addCheck(array &$checks, string $id, string $label, string $status, string $message, array $details = []): void {
        $checks[] = [
            'id' => $id,
            'label' => $label,
            'status' => $status,
            'message' => $message,
            'details' => $details,
        ];
    }
}

try {

$t = fn(string $key, array $vars = []): string => Translator::t("diagnostics.sys.$key", $vars);

// 1. PHP
$phpOk = version_compare(PHP_VERSION, '8.0.0', '>=');
addCheck($checks, 'php_version', $t('php'), $phpOk ? 'ok' : 'fail',
    $phpOk ? 'PHP ' . PHP_VERSION : $t('php_old', ['version' => PHP_VERSION]),
    ['version' => PHP_VERSION, 'sapi' => PHP_SAPI]);

// 2. Extensiones. La de la base de datos depende de cuál se use.
$isSqlite = Database::sqlitePath() !== null;
$requiredExt = ['curl', 'dom', 'json', 'openssl', 'mbstring', 'pdo', $isSqlite ? 'pdo_sqlite' : 'pdo_mysql'];
$missing = array_values(array_filter($requiredExt, fn($e) => !extension_loaded($e)));
addCheck($checks, 'php_extensions', $t('ext'), $missing ? 'fail' : 'ok',
    $missing ? $t('missing', ['list' => implode(', ', $missing)]) : $t('ext_ok'),
    ['required' => $requiredExt, 'missing' => $missing]);

// 3. Responder y seguir trabajando
$background = function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
addCheck($checks, 'fastcgi_finish_request', $t('background'), $background ? 'ok' : 'warn',
    $t($background ? 'background_ok' : 'background_warn'), ['sapi' => PHP_SAPI]);

// 4. Carpetas en las que la app escribe
$backendDir = dirname(__DIR__);
$writables = ['cache' => "$backendDir/cache", 'logs' => "$backendDir/logs", 'uploads' => "$backendDir/uploads", 'storage' => "$backendDir/storage"];
if ($isSqlite) $writables['database'] = dirname((string) Database::sqlitePath());
foreach ($writables as $key => $path) {
    $label = $t('dir', ['dir' => $key]);
    if (!is_dir($path)) {
        addCheck($checks, "dir_$key", $label, 'fail', $t('dir_missing'), ['path' => basename($path)]);
        continue;
    }
    // is_writable puede equivocarse: se intenta escribir de verdad.
    $testFile = $path . '/.diag_test_' . uniqid();
    $canWrite = is_writable($path) && @file_put_contents($testFile, 'x') !== false;
    if ($canWrite) @unlink($testFile);
    addCheck($checks, "dir_$key", $label, $canWrite ? 'ok' : 'fail', $t($canWrite ? 'dir_ok' : 'dir_readonly'),
        ['path' => basename($path), 'perms' => substr(sprintf('%o', @fileperms($path)), -4)]);
}

// 5. Base de datos
try {
    $db = Database::getInstance();
    $db->initSchema();
    $driver = $db->driver();
    if ($driver === 'mysql') {
        $tableNames = array_map(fn($r) => reset($r), $db->query("SHOW TABLES"));
    } else {
        $tableNames = array_column($db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"), 'name');
    }
    addCheck($checks, 'db_connection', $t('db'), 'ok',
        $t('db_ok', ['driver' => $driver === 'mysql' ? 'MySQL/MariaDB' : 'SQLite', 'count' => count($tableNames)]),
        ['driver' => $driver, 'tables' => count($tableNames)]);

    $requiredTables = ['audits', 'settings', 'audit_jobs', 'rate_limits', 'vulnerabilities'];
    $missingTables = array_values(array_diff($requiredTables, $tableNames));
    addCheck($checks, 'db_schema', $t('schema'), $missingTables ? 'fail' : 'ok',
        $missingTables ? $t('missing', ['list' => implode(', ', $missingTables)]) : $t('schema_ok'),
        ['missing' => $missingTables]);

    $pending = (new Migrator($db))->pending();
    addCheck($checks, 'db_migration', $t('migrations'), $pending ? 'warn' : 'ok',
        $pending ? $t('migrations_warn', ['count' => count($pending)]) : $t('migrations_ok'));
} catch (Throwable $e) {
    // Página pública: el mensaje del driver trae usuario, servidor y rutas.
    // El código basta para saber qué pasa; el detalle queda en el registro.
    Logger::error('diag: ' . $e->getMessage());
    $code = preg_match('/\[(\d{4})\]/', $e->getMessage(), $m) ? $m[1] : (string) $e->getCode();
    addCheck($checks, 'db_connection', $t('db'), 'fail', $t('db_fail', ['code' => $code]));
}

// 6. Contraseña de administrador: en .env o en la base (la guarda el asistente)
$hasAdminHash = !empty(env('ADMIN_PASSWORD_HASH', ''));
if (!$hasAdminHash) {
    try {
        $hasAdminHash = !empty(Database::getInstance()->scalar("SELECT value FROM settings WHERE `key` = 'admin_password_hash'"));
    } catch (Throwable $e) {}
}
addCheck($checks, 'env_admin_hash', $t('admin'), $hasAdminHash ? 'ok' : 'warn', $t($hasAdminHash ? 'admin_ok' : 'admin_warn'));

// 7. Reescritura de direcciones (si llegamos vía /api/diag, funciona)
$viaRewrite = str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/diag');
addCheck($checks, 'url_rewrite', $t('rewrite'), $viaRewrite ? 'ok' : 'warn', $t($viaRewrite ? 'rewrite_ok' : 'rewrite_warn'),
    ['requestUri' => $_SERVER['REQUEST_URI'] ?? '']);

// 8. Cola: un trabajo "running" de hace rato es que nadie limpia
try {
    $db = Database::getInstance();
    $stuck = (int) $db->scalar("SELECT COUNT(*) FROM audit_jobs WHERE status = 'running' AND started_at < ?", [$db->nowMinus(300)]);
    if ($stuck > 0) {
        addCheck($checks, 'cron_drain', $t('queue'), 'fail', $t('queue_stuck', ['count' => $stuck]), ['stuckJobs' => $stuck]);
    } elseif ((int) $db->scalar("SELECT COUNT(*) FROM audit_jobs") === 0) {
        addCheck($checks, 'cron_drain', $t('queue'), 'ok', $t('queue_empty'));
    } else {
        addCheck($checks, 'cron_drain', $t('queue'), 'ok', $t('queue_ok'));
    }
} catch (Throwable $e) {
    addCheck($checks, 'cron_drain', $t('queue'), 'warn', $t('unknown'));
}

// 9. Un intermediario desconocido hace que todos los visitantes parezcan uno.
$proxied = ClientIp::behindUnknownProxy();
addCheck($checks, 'visitor_ip', $t('visitor_ip'), $proxied ? 'warn' : 'ok', $t($proxied ? 'visitor_ip_warn' : 'visitor_ip_ok', ['ip' => $isAdmin ? ClientIp::get() : '']));

// 10. ¿Se llega a Google PageSpeed? (sale a internet: solo para el admin)
$reachable = false;
if ($isAdmin && function_exists('curl_init')) {
    $ch = curl_init('https://www.googleapis.com/discovery/v1/apis');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_NOBODY => true]);
    curl_exec($ch);
    $reachable = curl_errno($ch) === 0;
    curl_close($ch);
}
if ($isAdmin) addCheck($checks, 'google_pagespeed', 'Google PageSpeed', $reachable ? 'ok' : 'warn', $t($reachable ? 'google_ok' : 'google_warn'));

// 11. Memoria del servidor
try {
    $snap = SystemInfo::snapshot();
    addCheck($checks, 'system_ram', $t('ram'), 'ok', $snap['totalRamMb'] !== null
        ? $t('ram_ok', ['ram' => $snap['totalRamMb'], 'count' => $snap['recommendedConcurrency'] ?? '?'])
        : $t('ram_unknown'));
} catch (Throwable $e) {}

} catch (Throwable $globalError) {
    // Lo que haya roto el flujo normal va en el JSON, no en un 500.
    Logger::error('diag: ' . $globalError->getMessage());
    addCheck($checks, 'diag_internal_error', Translator::t('diagnostics.sys.internal'), 'fail',
        Translator::t('diagnostics.sys.internal_msg', ['error' => get_class($globalError)]),
        ['file' => basename($globalError->getFile()), 'line' => $globalError->getLine()]);
}

$summary = [
    'ok' => count(array_filter($checks, fn($c) => $c['status'] === 'ok')),
    'warn' => count(array_filter($checks, fn($c) => $c['status'] === 'warn')),
    'fail' => count(array_filter($checks, fn($c) => $c['status'] === 'fail')),
];
$overall = $summary['fail'] > 0 ? 'fail' : ($summary['warn'] > 0 ? 'warn' : 'ok');

// Cron health: cada cron registra su último run y aquí leemos el catálogo
// completo para saber cuáles están atrasados (sospecha de que el cron del
// sistema no está configurado correctamente).
$cronHealth = null;
if (!$isAdmin) {
    // Los mensajes de lo que va bien llevan versiones y cifras; los de lo que
    // falla se quedan, que son los que ayudan a arreglarlo.
    $checks = array_map(fn($c) => ['id' => $c['id'], 'label' => $c['label'], 'status' => $c['status'], 'message' => $c['status'] === 'ok' ? '' : $c['message']], $checks);
} else try {
    $cronHealth = CronHealth::summary();
} catch (Throwable $e) { /* tolerar ausencia temporal de la clase */ }

Response::success([
    'overall' => $overall,
    'summary' => $summary,
    'checks' => $checks,
    'cronHealth' => $cronHealth,
    'generatedAt' => date('c'),
]);
