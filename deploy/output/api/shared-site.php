<?php
/**
 * GET /api/shared-site.php?token=… — revisión de sitio compartida por enlace.
 * Público y de solo lectura; el admin puede retirar el enlace cuando quiera.
 */
require_once __DIR__ . '/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}
header('X-Robots-Tag: noindex');
$scan = (new SiteAudit())->getShared((string) ($_GET['token'] ?? ''));
if (!$scan) Response::error(Translator::t('admin_api.site_audit.not_found'), 404);
Response::success($scan);
