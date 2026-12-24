<?php
/**
 * Cron: mira en GitHub si hay versión nueva de los plugins. No la publica: la
 * aprueba el administrador en /admin/plugin-vault.
 *
 * Llamarlo con el cron del sistema o un wp-cron-style hit:
 *   30 3 1 * *  /usr/bin/php /var/www/audit/cron/refresh-plugin-vault.php
 *   (1ro de cada mes a las 03:30)
 *
 * También se puede invocar vía web con un token:
 *   curl https://audit.tu-dominio.com/cron/refresh-plugin-vault.php?token=$CRON_TOKEN
 *   (en ese caso se valida CRON_TOKEN del .env contra ?token)
 */

// Si está corriendo por web, validar token. Unificado con el resto de
// crons: nombre estándar CRON_SECRET_TOKEN + ensureCronToken() para
// instalaciones que no tengan el var configurado en .env.
if (PHP_SAPI !== 'cli') {
    require_once dirname(__DIR__) . '/api/bootstrap.php';
    $expected = '';
    try { $expected = QueueManager::ensureCronToken(); } catch (Throwable $e) {}
    $given = (string) ($_GET['token'] ?? '');
    if ($expected === '' || !hash_equals($expected, $given)) {
        http_response_code(403);
        exit('Forbidden');
    }
    header('Content-Type: text/plain');
} else {
    // CLI: cargar entorno manualmente
    require_once dirname(__DIR__) . '/config/env.php';
    // Autoload mínimo
    spl_autoload_register(function ($class) {
        foreach (['lib', 'lib/db', 'analyzers'] as $dir) {
            $f = dirname(__DIR__) . '/' . $dir . '/' . $class . '.php';
            if (file_exists($f)) { require_once $f; return; }
        }
    });
}

set_time_limit(300);

$results = Housekeeping::pluginVault();
foreach ($results as $slug => $status) {
    echo '[' . date('c') . "] $slug: " . ($status === null ? 'FAIL' : "OK · v{$status['version']} · " . round(($status['sizeBytes'] ?? 0) / 1024) . ' KB') . "\n";
}
exit(in_array(null, $results, true) ? 1 : 0);
