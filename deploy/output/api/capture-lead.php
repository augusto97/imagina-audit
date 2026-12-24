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
$missing = LeadCapture::missing($lead);
if ($missing !== null) {
    Response::error(Translator::t($missing), 400);
}

try {
    if (!RateLimiter::allow('capture-lead', RateLimiter::ip(), 20)
        || !RateLimiter::allow('capture-lead', "audit:$auditId", 10)) {
        Response::error(Translator::t('api.lead.rate_limit'), 429);
    }

    $db = Database::getInstance();
    $audit = $db->queryOne(
        "SELECT id, user_id, monitor_id, was_private FROM audits WHERE id = ? AND is_deleted = 0",
        [$auditId]
    );
    // El informe de un cliente solo pide contacto con el modo de vista previa.
    // En el otro, quien tuviera el enlace podía apuntar datos falsos en él.
    $owned = $audit && ($audit['user_id'] !== null || $audit['monitor_id'] !== null || (int) $audit['was_private'] === 1);
    if (!$audit || ($owned && !LeadCapture::isGated())) {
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

LeadNotifier::captured($auditId, $lead);
