<?php
/**
 * /admin/proposals.php — propuesta comercial de un informe.
 *
 * GET    ?auditId=…  → { proposal, draft, plans }
 * PUT    → body { auditId, data }
 * POST   → body { auditId, action: 'share', enable }
 * DELETE ?auditId=…
 */
require_once dirname(__DIR__) . '/bootstrap.php';
Auth::requireAuth();
session_write_close();

$proposals = new Proposal();
$method = $_SERVER['REQUEST_METHOD'];
$body = in_array($method, ['PUT', 'POST'], true) ? Response::getJsonBody() : [];
$auditId = (string) ($body['auditId'] ?? $_GET['auditId'] ?? '');
if ($auditId === '') Response::error(Translator::t('admin_api.common.id_required'));
$found = fn(?array $p) => $p ? Response::success($p) : Response::error(Translator::t('admin_api.lead_detail.not_found'), 404);

try {
    switch ($method) {
        case 'GET':
            $draft = $proposals->draft($auditId);
            if (!$draft) $found(null);
            Response::success([
                'proposal' => $proposals->get($auditId),
                'draft' => $draft,
                'plans' => array_map(
                    fn($p) => ['name' => $p['name'] ?? '', 'price' => Proposal::number($p['price'] ?? null), 'currency' => $p['currency'] ?? 'USD'],
                    (array) (Scoring::config()['plans'] ?? [])
                ),
            ]);
        case 'PUT':
            $found($proposals->save($auditId, (array) ($body['data'] ?? [])));
        case 'POST':
            $found($proposals->share($auditId, !empty($body['enable'])));
        case 'DELETE':
            $proposals->delete($auditId);
            Response::success();
        default:
            Response::error(Translator::t('api.common.method_not_allowed'), 405);
    }
} catch (Throwable $e) {
    Logger::error('proposals.php: ' . $e->getMessage());
    Response::error(Translator::t('api.common.internal_error'), 500);
}
