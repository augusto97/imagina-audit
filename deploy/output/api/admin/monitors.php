<?php
/**
 * /admin/monitors.php — sitios vigilados.
 *
 * GET               → lista            GET ?id=N → detalle con historial
 * POST              → body { action: 'create' | 'update' (id) | 'run' (id) | 'share' (id, enable) | 'baseline' (id, runId) }
 * DELETE ?id=N      → deja de vigilar (los informes quedan)
 */
require_once dirname(__DIR__) . '/bootstrap.php';
Auth::requireAuth();
session_write_close();

$monitors = new Monitor();
$method = $_SERVER['REQUEST_METHOD'];
$found = fn(?array $m) => $m ? Response::success($m) : Response::error(Translator::t('admin_api.monitor.not_found'), 404);

try {
    if ($method === 'GET') {
        // El cron puede tardar unos minutos: si ya hay resultado, se recoge ahora.
        $monitors->collect();
        if (isset($_GET['id'])) $found($monitors->get((int) $_GET['id']));
        Response::success(['monitors' => $monitors->all()]);
    }
    if ($method === 'DELETE') {
        $monitors->delete((int) ($_GET['id'] ?? 0));
        Response::success();
    }
    if ($method !== 'POST') Response::error(Translator::t('api.common.method_not_allowed'), 405);

    $body = Response::getJsonBody();
    $id = (int) ($body['id'] ?? 0);
    switch ($body['action'] ?? '') {
        case 'create':
        case 'update':
            try {
                $body['url'] = UrlValidator::validate((string) ($body['url'] ?? ''));
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage());
            }
            $isNew = $body['action'] === 'create';
            if (!$isNew && !$monitors->get($id)) $found(null);
            $saved = $monitors->save($body, $isNew ? null : $id);
            // La primera revisión empieza ya: es el "antes".
            $found($isNew && $saved['isActive'] ? $monitors->start($saved['id']) : $saved);
        case 'run':
            $found($monitors->runNow($id));
        case 'share':
            $found($monitors->share($id, !empty($body['enable'])));
        case 'baseline':
            $found($monitors->setBaseline($id, (int) ($body['runId'] ?? 0)));
        default:
            Response::error(Translator::t('admin_api.monitor.invalid_action'));
    }
} catch (Throwable $e) {
    Logger::error('monitors.php: ' . $e->getMessage());
    Response::error(Translator::t('api.common.internal_error'), 500);
}
