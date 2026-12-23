<?php
/**
 * GET /api/shared-waterfall.php?token=… — waterfall compartido por enlace.
 *
 * Público y de solo lectura. El token (160 bits) lo genera el admin y puede
 * retirarlo cuando quiera; no expone notas ni otras pruebas.
 */
require_once __DIR__ . '/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

header('X-Robots-Tag: noindex');
$run = (new PerfLab())->getShared((string) ($_GET['token'] ?? ''));
if (!$run) Response::error(Translator::t('admin_api.perf_lab.not_found'), 404);
Response::success($run);
