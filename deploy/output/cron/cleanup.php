<?php
/**
 * ═══════════════════════════════════════════════════════════════
 * CRON — Limpieza diaria de registros caducados
 * Frecuencia recomendada: diario a las 3:00 AM
 * Comando cPanel:
 *   php /home/TUUSUARIO/public_html/audit/cron/cleanup.php
 * ═══════════════════════════════════════════════════════════════
 *
 * Ejecutable por CLI o por HTTP con token (?token=XXX). Si no está programado,
 * lo hace el cron de la cola una vez al día (lib/Housekeeping.php).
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

try {
    Database::getInstance()->initSchema();
    $stats = Housekeeping::cleanup();
} catch (Throwable $e) {
    $stats = ['errors' => [$e->getMessage()]];
}

if (php_sapi_name() === 'cli') {
    echo '[' . date('Y-m-d H:i:s') . '] cleanup: ' . Housekeeping::line($stats) . PHP_EOL;
    foreach ($stats['errors'] as $err) echo "  err: $err" . PHP_EOL;
    exit($stats['errors'] ? 1 : 0);
}
header('Content-Type: application/json');
echo json_encode(['success' => true, 'stats' => $stats]);
