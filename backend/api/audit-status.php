<?php
/**
 * GET /api/audit-status?id=X — Obtiene resultado de auditoría por ID
 */
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

$id = is_string($_GET['id'] ?? null) ? trim($_GET['id']) : '';
if ($id === '') {
    Response::error(Translator::t('api.audit.id_required'));
}

try {
    $db = Database::getInstance();
    $audit = $db->queryOne(
        "SELECT result_json, user_id, lead_name, lead_email, lead_whatsapp FROM audits WHERE id = ? AND is_deleted = 0",
        [$id]
    );
    $result = $audit ? JsonStore::decode($audit['result_json']) : null;
    if (!is_array($result)) {
        Response::error(Translator::t('api.audit.not_found'), 404);
    }

    $privileged = PublicReport::isPrivileged($audit['user_id'] !== null ? (int) $audit['user_id'] : null);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

    // El análisis interno no sale por esta ruta ni siquiera para el admin: el
    // panel lo lee de api/admin/lead-detail.php.
    $result = PublicReport::strip($result);
    // Re-evaluar scores con la config ACTUAL — sin esto, audits viejos
    // muestran su score original aunque el admin haya ajustado pesos /
    // thresholds / disabled metrics. Coherencia para el cliente.
    $result = Scoring::recalculate($result);
    // `_leadCaptured` y `locked` le dicen al frontend si debe pedir los datos;
    // los del contacto nunca se exponen.
    $result = PublicReport::forViewer($result, $audit, $privileged);
    $result['id'] = $id;

    Response::success($result);
} catch (Throwable $e) {
    Logger::error('Error obteniendo auditoría: ' . $e->getMessage());
    Response::error(Translator::t('api.audit.fetch_error'), 500);
}
