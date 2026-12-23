<?php
/**
 * ═══════════════════════════════════════════════════════════════
 * CRON — Limpieza diaria de registros caducados
 * Frecuencia recomendada: diario a las 3:00 AM
 * Comando cPanel:
 *   php /home/TUUSUARIO/public_html/audit/cron/cleanup.php
 * ═══════════════════════════════════════════════════════════════
 *
 * Ejecutable por CLI o por HTTP con token (?token=XXX).
 *
 * Acciones:
 *   - Borra rate_limits de más de 1 hora.
 *   - Borra login_attempts de más de 15 minutos.
 *   - Olvida la IP de los análisis de más de 30 días.
 *   - Borra los restos de informes eliminados (cola, snapshots, checklist).
 *   - Borra archivos de cache expirados.
 *   - Rota logs > 30 días (Logger::rotate).
 */

// Bootstrap mínimo antes del check del token: necesitamos QueueManager
// para resolver el token efectivo (auto-generado en settings si no hay
// CRON_SECRET_TOKEN en .env). Mismo patrón que drain-queue.php.
require_once dirname(__DIR__) . '/config/env.php';
spl_autoload_register(function (string $class) {
    $paths = [dirname(__DIR__) . '/lib/' . $class . '.php', dirname(__DIR__) . '/lib/db/' . $class . '.php', dirname(__DIR__) . '/analyzers/' . $class . '.php'];
    foreach ($paths as $p) { if (file_exists($p)) { require_once $p; return; } }
});

if (php_sapi_name() !== 'cli') {
    $token = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
    $expected = '';
    try { $expected = QueueManager::ensureCronToken(); } catch (Throwable $e) {}
    // Si no podemos resolver token (DB caída, instalación rota), denegamos:
    // antes el fallback al literal 'cambiar-este-token' dejaba el endpoint
    // accesible públicamente a cualquiera. Mejor negar que loggear.
    if ($expected === '' || !hash_equals($expected, $token)) {
        http_response_code(403);
        die('Acceso denegado');
    }
}

set_time_limit(120);

$stats = ['rate_limits' => 0, 'login_attempts' => 0, 'audit_jobs' => 0, 'audits_retention' => 0, 'ips' => 0, 'orphans' => 0, 'cache_files' => 0, 'log_files' => 0, 'errors' => []];

try {
    $db = Database::getInstance();
    $db->initSchema();

    // Rate limits (ventana de 1 hora)
    $stats['rate_limits'] = $db->execute("DELETE FROM rate_limits WHERE request_time < ?", [$db->nowMinus(3600)]);

    // Login attempts (ventana de 15 minutos)
    try {
        foreach (['login_attempts', 'user_login_attempts'] as $table) {
            $stats['login_attempts'] += $db->execute("DELETE FROM $table WHERE attempted_at < ?", [$db->nowMinus(LoginThrottle::WINDOW)]);
        }
    } catch (Throwable $e) {
        // Tabla podría no existir aún si nadie ha intentado loguearse
    }

    // Audit jobs completed/failed viejos — ya se guardó el resultado en `audits`,
    // no hace falta mantener el registro de la cola más allá del período de
    // retención. Además, liberar espacio e índice hace el dequeue más rápido.
    try {
        $defaults = require dirname(__DIR__) . '/config/defaults.php';
        $retentionDays = (int) ($defaults['audit_jobs_retention_days'] ?? 7);
        if ($retentionDays > 0) {
            $stats['audit_jobs'] = $db->execute(
                "DELETE FROM audit_jobs
                 WHERE status IN ('completed', 'failed')
                 AND completed_at < ?",
                [$db->nowMinus($retentionDays * 86400)]
            );
        }
    } catch (Throwable $e) {
        $stats['errors'][] = 'audit_jobs cleanup: ' . $e->getMessage();
    }

    // Retención de INFORMES de auditoría (tabla `audits`).
    // Configurable desde el admin: master switch `audits_retention_enabled`
    // + ventana en meses `audits_retention_months`. Los informes con
    // is_pinned=1 quedan excluidos del borrado.
    try {
        $enabledRow = $db->queryOne("SELECT value FROM settings WHERE `key` = 'audits_retention_enabled'");
        $monthsRow = $db->queryOne("SELECT value FROM settings WHERE `key` = 'audits_retention_months'");

        // Settings en DB ganan sobre defaults
        $enabled = $enabledRow ? filter_var($enabledRow['value'], FILTER_VALIDATE_BOOLEAN) : (bool) ($defaults['audits_retention_enabled'] ?? false);
        $months = $monthsRow && is_numeric($monthsRow['value'])
            ? (int) $monthsRow['value']
            : (int) ($defaults['audits_retention_months'] ?? 6);

        if ($enabled && $months >= 1) {
            $days = $months * 30;
            $stats['audits_retention'] = $db->execute(
                "DELETE FROM audits
                 WHERE created_at < ?
                 AND is_pinned = 0
                 AND NOT EXISTS (SELECT 1 FROM proposals p WHERE p.audit_id = audits.id)",
                [$db->nowMinus($days * 86400)]
            );
            if ($stats['audits_retention'] > 0) {
                Logger::info("Retención: eliminados {$stats['audits_retention']} informes >$months meses");
            }
        }
    } catch (Throwable $e) {
        $stats['errors'][] = 'audits retention: ' . $e->getMessage();
    }

    // Datos personales: después de la retención, para barrer también sus restos.
    try {
        $stats['orphans'] = AuditData::sweepOrphans($db);
        $stats['ips'] = AuditData::forgetIps($db);
        $stats['outbox'] = Outbox::prune();
    } catch (Throwable $e) {
        $stats['errors'][] = 'datos personales: ' . $e->getMessage();
    }
} catch (Throwable $e) {
    $stats['errors'][] = 'DB cleanup: ' . $e->getMessage();
}

// Cache files expirados
try {
    $cacheDir = dirname(__DIR__) . '/cache';
    $ttl = (int) (env('CACHE_TTL_SECONDS', 86400));
    $cutoff = time() - $ttl;
    if (is_dir($cacheDir)) {
        foreach ([...(glob($cacheDir . '/*.json') ?: []), ...(glob($cacheDir . '/og-*.png') ?: [])] as $file) {
            if (filemtime($file) < $cutoff) {
                @unlink($file);
                $stats['cache_files']++;
            }
        }
    }
} catch (Throwable $e) {
    $stats['errors'][] = 'Cache cleanup: ' . $e->getMessage();
}

// Rotación de logs
try {
    $before = count(glob(dirname(__DIR__) . '/logs/*.log') ?: []);
    Logger::rotate();
    $after = count(glob(dirname(__DIR__) . '/logs/*.log') ?: []);
    $stats['log_files'] = max(0, $before - $after);
} catch (Throwable $e) {
    $stats['errors'][] = 'Log rotation: ' . $e->getMessage();
}

$msg = sprintf(
    '[%s] cleanup: rate_limits=%d login_attempts=%d audit_jobs=%d audits_retention=%d ips=%d orphans=%d cache_files=%d log_files=%d errors=%d',
    date('Y-m-d H:i:s'),
    $stats['rate_limits'], $stats['login_attempts'], $stats['audit_jobs'],
    $stats['audits_retention'], $stats['ips'], $stats['orphans'], $stats['cache_files'], $stats['log_files'],
    count($stats['errors'])
);

CronHealth::markRun('cleanup', null, $msg);

if (php_sapi_name() === 'cli') {
    echo $msg . PHP_EOL;
    foreach ($stats['errors'] as $err) echo "  err: $err" . PHP_EOL;
    exit(count($stats['errors']) > 0 ? 1 : 0);
} else {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'stats' => $stats]);
}
