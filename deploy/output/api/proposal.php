<?php
/**
 * GET /api/proposal.php?token=… — propuesta comercial compartida con el cliente.
 * Público y de solo lectura; el admin puede retirar el enlace cuando quiera.
 */
require_once __DIR__ . '/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}
header('X-Robots-Tag: noindex');
$proposal = (new Proposal())->getShared((string) ($_GET['token'] ?? ''));
if (!$proposal) Response::error(Translator::t('admin_api.lead_detail.not_found'), 404);
Response::success($proposal);
