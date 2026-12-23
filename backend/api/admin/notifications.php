<?php
/**
 * /admin/notifications.php — avisos que salen de la app (correos y webhooks).
 *
 * GET   → envíos con problemas
 * POST  → body { action: 'test-webhook' (url) | 'retry' (id) | 'send-report' (auditId) }
 */
require_once dirname(__DIR__) . '/bootstrap.php';
Auth::requireAuth();
session_write_close();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    Response::success(['problems' => Outbox::problems()]);
}
if ($method !== 'POST') Response::error(Translator::t('api.common.method_not_allowed'), 405);

$body = Response::getJsonBody();
$res = match ($body['action'] ?? '') {
    'test-webhook' => (function () use ($body) {
        $url = trim((string) ($body['url'] ?? '')) ?: LeadNotifier::webhookUrl();
        if ($url === '') Response::error(Translator::t('admin_api.outbox.webhook_required'));
        return LeadNotifier::testWebhook($url);
    })(),
    'retry' => Outbox::sendNow((int) ($body['id'] ?? 0)),
    'send-report' => LeadNotifier::sendReport((string) ($body['auditId'] ?? '')),
    default => Response::error(Translator::t('admin_api.monitor.invalid_action')),
};
if (empty($res['ok'])) Response::error((string) ($res['error'] ?? ''), 422);
Response::success(['problems' => Outbox::problems()]);
