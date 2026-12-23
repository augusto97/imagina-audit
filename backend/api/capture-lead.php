<?php
/**
 * POST /api/capture-lead — Captura los datos de contacto de un lead para
 * un audit ya existente y desbloquea el informe completo (modo 'gated').
 *
 * Body JSON: { auditId, leadEmail?, leadName?, leadWhatsapp?, leadCompany? }
 *
 * Flujo:
 *   1. Valida los campos obligatorios según la config de leadCapture.
 *   2. Limita los intentos por IP y por informe.
 *   3. Guarda el contacto SOLO si el informe aún no tiene ninguno. Si ya lo
 *      tiene responde igual ({ unlocked: true, alreadyCaptured: true }), sin
 *      escribir ni enviar correos.
 *   4. Responde { unlocked: true }: el frontend vuelve a pedir el informe, que
 *      ahora llega completo.
 *   5. Avisa al admin y envía el enlace al prospecto, ya respondida la petición.
 *
 * Endpoint PÚBLICO (sin auth): el prospecto anónimo es justamente quien
 * entrega sus datos.
 */
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

$body = Response::getJsonBody();
$auditId = is_string($body['auditId'] ?? null) ? trim($body['auditId']) : '';
if ($auditId === '') {
    Response::error(Translator::t('api.audit.id_required'), 400);
}

$lead = LeadCapture::clean($body);
$required = LeadCapture::config();
if ($required['requireEmail'] && $lead['leadEmail'] === '') {
    Response::error(Translator::t('api.lead.email_required'), 400);
}
if ($lead['leadEmail'] !== '' && !LeadCapture::validEmail($lead['leadEmail'])) {
    Response::error(Translator::t('api.lead.email_invalid'), 400);
}
if ($required['requireName'] && $lead['leadName'] === '') {
    Response::error(Translator::t('api.lead.name_required'), 400);
}
if ($required['requireWhatsapp'] && $lead['leadWhatsapp'] === '') {
    Response::error(Translator::t('api.lead.whatsapp_required'), 400);
}
// Sin campos obligatorios, un envío vacío no puede desbloquear nada: no
// dejaría contacto y el informe seguiría cerrado.
if (!LeadCapture::isCaptured(['lead_name' => $lead['leadName'], 'lead_email' => $lead['leadEmail'], 'lead_whatsapp' => $lead['leadWhatsapp']])) {
    Response::error(Translator::t('api.lead.contact_required'), 400);
}

try {
    if (!RateLimiter::allow('capture-lead', RateLimiter::ip(), 20)
        || !RateLimiter::allow('capture-lead', "audit:$auditId", 10)) {
        Response::error(Translator::t('api.lead.rate_limit'), 429);
    }

    $db = Database::getInstance();
    $audit = $db->queryOne(
        "SELECT id, url, domain, global_score, global_level FROM audits WHERE id = ? AND is_deleted = 0",
        [$auditId]
    );
    if (!$audit) {
        Response::error(Translator::t('api.audit.not_found'), 404);
    }

    if (!LeadCapture::store($db, $auditId, $lead)) {
        Response::success(['unlocked' => true, 'alreadyCaptured' => true]);
    }
} catch (Throwable $e) {
    Logger::error('Error capturando lead: ' . $e->getMessage());
    Response::error(Translator::t('api.lead.capture_error'), 500);
}

Response::sendAndContinue(['unlocked' => true]);

$auditMeta = [
    'domain' => $audit['domain'],
    'url' => $audit['url'],
    'globalScore' => $audit['global_score'],
    'globalLevel' => $audit['global_level'],
];
QueueManager::notifyLead($auditMeta, $lead);
QueueManager::sendLeadAuditEmail($auditId, $lead['leadEmail'], $auditMeta);
