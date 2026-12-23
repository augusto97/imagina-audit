<?php
/**
 * GET /api/progress.php?token=… — evolución de un sitio vigilado, para el cliente.
 *
 * Público y de solo lectura. El token (160 bits) lo genera el admin y puede
 * retirarlo cuando quiera.
 */
require_once __DIR__ . '/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}
header('X-Robots-Tag: noindex');
$data = (new Monitor())->getShared((string) ($_GET['token'] ?? ''));
if (!$data) Response::error(Translator::t('admin_api.monitor.not_found'), 404);
Response::success($data);
