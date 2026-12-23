<?php
/**
 * /admin/site-audit.php — revisión de varias páginas de un sitio.
 *
 * GET           → lista            GET ?id=N → resultado
 * POST          → body { action: 'create' (url, maxPages) | 'step' (id) | 'share' (id, enable) }
 * DELETE ?id=N  → borra la revisión
 */
require_once dirname(__DIR__) . '/bootstrap.php';
Auth::requireAuth();
session_write_close();

$audit = new SiteAudit();
$method = $_SERVER['REQUEST_METHOD'];
$found = fn(?array $r) => $r ? Response::success($r) : Response::error(Translator::t('admin_api.site_audit.not_found'), 404);

try {
    if ($method === 'GET') {
        if (isset($_GET['id'])) $found($audit->get((int) $_GET['id']));
        Response::success(['scans' => $audit->all()]);
    }
    if ($method === 'DELETE') {
        $audit->delete((int) ($_GET['id'] ?? 0));
        Response::success();
    }
    if ($method !== 'POST') Response::error(Translator::t('api.common.method_not_allowed'), 405);

    $body = Response::getJsonBody();
    $id = (int) ($body['id'] ?? 0);
    switch ($body['action'] ?? '') {
        case 'create':
            try {
                $url = UrlValidator::validate((string) ($body['url'] ?? ''));
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage());
            }
            $found($audit->create($url, (int) ($body['maxPages'] ?? 25)));
        case 'step':
            $found($audit->step($id));
        case 'share':
            $found($audit->share($id, !empty($body['enable'])));
        default:
            Response::error(Translator::t('admin_api.site_audit.invalid_action'));
    }
} catch (Throwable $e) {
    Logger::error('site-audit.php: ' . $e->getMessage());
    Response::error(Translator::t('api.common.internal_error'), 500);
}
