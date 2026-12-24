<?php
/**
 * Snapshot de WordPress (plugin wp-snapshot)
 *
 * POST /api/admin/snapshot.php
 *   Body: { auditId, jsonData }
 *   Guarda el snapshot para una auditoría, ejecuta el analyzer y re-ejecuta
 *   la auditoría completa inyectando los datos del snapshot.
 *
 * GET /api/admin/snapshot.php?audit_id=X
 *   Retorna el snapshot + análisis de una auditoría.
 *
 * DELETE /api/admin/snapshot.php?audit_id=X
 *   Elimina el snapshot de una auditoría.
 *
 * NOTA: La obtención por URL share se quitó — muchos hostings bloquean
 * fetches externos a la página share (WAF, UA blocking, auth checks), así
 * que obliga al operador a subir el JSON manualmente. Es más confiable.
 */

require_once __DIR__ . '/../bootstrap.php';

$db = Database::getInstance();
$method = $_SERVER['REQUEST_METHOD'];

// Los tres métodos aceptan admin o dueño del audit (P5.12).
// - GET: leer snapshot
// - POST: subir snapshot + re-ejecutar audit
// - DELETE: quitar snapshot
// Las mutaciones verifican CSRF contra la sesión activa (admin o user)
// dentro de AuditAccess::require.
$postBody = null;
if ($method === 'POST') {
    $postBody = Response::getJsonBody(10 * 1024 * 1024, 128);
    $auditIdForAccess = (string) ($postBody['auditId'] ?? '');
    if ($auditIdForAccess === '') {
        Response::error(Translator::t('admin_api.snapshot.audit_id_required'), 400);
    }
} else {
    $auditIdForAccess = (string) ($_GET['audit_id'] ?? '');
    if ($auditIdForAccess === '') {
        Response::error(Translator::t('admin_api.common.audit_id_required'), 400);
    }
}
AuditAccess::require($auditIdForAccess);

// La tabla wp_snapshots se crea vía el migrator (0001_initial.sql).
// El bloque ad-hoc legacy quedó removido en P7-cleanup.

if ($method === 'GET') {
    $auditId = $_GET['audit_id'] ?? '';
    if (empty($auditId)) Response::error(Translator::t('admin_api.common.audit_id_required'), 400);

    $row = $db->queryOne("SELECT source, source_url, snapshot_json, analysis_json, created_at FROM wp_snapshots WHERE audit_id = ?", [$auditId]);
    if (!$row) Response::success(null);

    Response::success([
        'source' => $row['source'],
        'sourceUrl' => $row['source_url'],
        'snapshot' => JsonStore::decode($row['snapshot_json']),
        'analysis' => $row['analysis_json'] ? JsonStore::decode($row['analysis_json']) : null,
        'createdAt' => $row['created_at'],
    ]);
}

if ($method === 'DELETE') {
    $auditId = $_GET['audit_id'] ?? '';
    if (empty($auditId)) Response::error(Translator::t('admin_api.common.audit_id_required'), 400);
    $db->execute("DELETE FROM wp_snapshots WHERE audit_id = ?", [$auditId]);
    Response::success(['ok' => true]);
}

if ($method === 'POST') {
    // El body ya fue leído arriba (para validar ownership contra auditId).
    // Reutilizamos en vez de re-leer php://input — no siempre se puede en
    // todos los SAPIs.
    $body = $postBody ?? [];
    $auditId = (string) ($body['auditId'] ?? $auditIdForAccess);

    $jsonData = $body['jsonData'] ?? null;
    if (empty($jsonData)) Response::error(Translator::t('admin_api.snapshot.json_data_required'), 400);

    $snapshotData = null;
    if (is_string($jsonData)) {
        if (strlen($jsonData) > 10 * 1024 * 1024) {
            Response::error(Translator::t('admin_api.snapshot.json_data_too_big'), 413);
        }
        $snapshotData = json_decode($jsonData, true, 128);
        if (json_last_error() !== JSON_ERROR_NONE) {
            Response::error(Translator::t('admin_api.snapshot.json_invalid_reason', ['reason' => json_last_error_msg()]), 400);
        }
    } elseif (is_array($jsonData)) {
        $snapshotData = $jsonData;
    }

    if (!is_array($snapshotData)) {
        Response::error(Translator::t('admin_api.snapshot.json_invalid'), 400);
    }

    // Validar estructura esperada de wp-snapshot
    if (!isset($snapshotData['sections']) || !is_array($snapshotData['sections'])) {
        Response::error(Translator::t('admin_api.snapshot.missing_sections'), 422);
    }
    if (count($snapshotData['sections']) > 200) {
        Response::error(Translator::t('admin_api.snapshot.too_many_sections'), 422);
    }

    // Subirlo repite el análisis entero: a una cuenta de cliente se le limita.
    $owner = Auth::checkAuth() ? null : UserAuth::currentUser();
    if ($owner && !RateLimiter::allow('snapshot', "user:{$owner['id']}", 10)) {
        Response::error(Translator::t('admin_api.snapshot.rate_limit'), 429);
    }

    // Run standalone analyzer for preview
    try {
        $analyzer = new WpSnapshotAnalyzer($snapshotData);
        $analysis = $analyzer->analyze();
    } catch (Throwable $e) {
        Logger::error('WpSnapshotAnalyzer falló: ' . $e->getMessage());
        Response::error(Translator::t('admin_api.snapshot.analyze_error', ['details' => $e->getMessage()]), 500);
    }

    // Save snapshot to DB (upsert) — comprimido con gzip
    $snapshotJson = JsonStore::encode($snapshotData);
    $analysisJson = JsonStore::encode($analysis);

    $db->upsert(
        'wp_snapshots',
        [
            'audit_id' => $auditId,
            'source' => 'upload',
            'source_url' => null,
            'snapshot_json' => $snapshotJson,
            'analysis_json' => $analysisJson,
            'created_at' => date('Y-m-d H:i:s'),
        ],
        ['audit_id'],
        ['source', 'source_url', 'snapshot_json', 'analysis_json', 'created_at']
    );

    // Re-run full audit with snapshot data injected
    $reauditResult = null;
    // Corre dentro de esta petición, así que ocupa un hueco como los demás.
    $slot = AuditOrchestrator::generateUuid();
    if (!QueueManager::reserveSlot($slot, 'snapshot', ['source' => 'snapshot'], RateLimiter::ip())) {
        header('Retry-After: 60');
        Response::error(Translator::t('api.compare.busy'), 503);
    }
    try {
        $auditRow = $db->queryOne("SELECT url, lang, result_json FROM audits WHERE id = ?", [$auditId]);
        if ($auditRow && !empty($auditRow['url'])) {
            set_time_limit(120);
            ini_set('memory_limit', '256M');
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $orchestrator = new AuditOrchestrator($auditRow['url'], [], $snapshotData);
            // El informe sigue en el idioma en que se pidió, no en el del panel.
            $reauditResult = ReportSummary::inLang(
                ReportSummary::langOf(JsonStore::decode($auditRow['result_json']) ?? [], $auditRow['lang']),
                fn() => $orchestrator->run()
            );

            // Keep original audit ID and timestamp
            $reauditResult['id'] = $auditId;

            $perfData = QueueManager::takePerformance($reauditResult);
            $resultJson = JsonStore::encode($reauditResult);
            $waterfallJson = JsonStore::encode($perfData);

            $db->execute(
                "UPDATE audits SET global_score = ?, global_level = ?, scan_duration_ms = ?, result_json = ?, waterfall_json = ? WHERE id = ?",
                [$reauditResult['globalScore'], $reauditResult['globalLevel'], $reauditResult['scanDurationMs'], $resultJson, $waterfallJson, $auditId]
            );

            // Si el audit está atado a un proyecto, reconciliar checklist vivo
            // con las métricas enriquecidas por el snapshot (wp-snapshot abre
            // ~30 métricas extra que el analyzer público no puede ver).
            $projectRow = $db->queryOne("SELECT project_id FROM audits WHERE id = ?", [$auditId]);
            $projectIdOfAudit = $projectRow && $projectRow['project_id'] !== null ? (int) $projectRow['project_id'] : null;
            if ($projectIdOfAudit !== null) {
                try {
                    Project::reconcileChecklist($db, $projectIdOfAudit, Project::flattenMetrics($reauditResult));
                } catch (Throwable $e) {
                    Logger::warning('reconcileChecklist post-snapshot falló: ' . $e->getMessage());
                }
            }

            Logger::info("Re-audit con snapshot completada para audit $auditId: score {$reauditResult['globalScore']}");
        }
    } catch (Throwable $e) {
        Logger::error("Re-audit con snapshot falló para audit $auditId: " . $e->getMessage());
    } finally {
        $db->execute('DELETE FROM audit_jobs WHERE audit_id = ?', [$slot]);
        if (QueueManager::queuedCount() > 0) QueueManager::kickDrain();
    }

    Response::success([
        'ok' => true,
        'analysis' => $analysis,
        'reaudit' => $reauditResult !== null,
        'newScore' => $reauditResult['globalScore'] ?? null,
        'generatedAt' => $snapshotData['generated_at'] ?? null,
        'siteName' => $snapshotData['site_name'] ?? null,
    ]);
}
