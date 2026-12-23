<?php
/**
 * Endpoint unificado de scoring para el panel admin.
 *
 *   GET                              → catálogo + settings actuales + audit
 *                                       reciente para preview
 *   POST { action: 'preview', config } → recalcula un audit con config
 *                                       propuesta sin guardar
 *   POST { action: 'save', config }   → persiste todos los settings de
 *                                       scoring en una sola llamada
 *   POST { action: 'recalc' }         → pone al día una tanda de notas
 *                                       guardadas; devuelve cuántas faltan
 */
require_once dirname(__DIR__) . '/bootstrap.php';
Auth::requireAuth();

$db = Database::getInstance();
$method = $_SERVER['REQUEST_METHOD'];
$defaults = require dirname(__DIR__, 2) . '/config/defaults.php';

/** Config actual con sus tipos (DB > defaults), solo las claves de esta página. */
function loadCurrentConfig(): array {
    Scoring::resetConfig();
    return array_intersect_key(Scoring::config(), array_flip(Scoring::settingKeys()));
}

if ($method === 'GET') {
    $modules = MetricCatalog::all();
    unset($modules['wp_internal']); // tiene nota propia, no entra en la global
    $config = loadCurrentConfig();

    // Informe reciente para la vista previa
    $previewAudit = null;
    try {
        $row = $db->queryOne(
            "SELECT id, url, domain, global_score, global_level FROM audits WHERE is_deleted = 0 ORDER BY created_at DESC LIMIT 1"
        );
        if ($row) {
            $previewAudit = [
                'id' => $row['id'], 'url' => $row['url'], 'domain' => $row['domain'],
                'currentScore' => (int) $row['global_score'], 'currentLevel' => $row['global_level'],
            ];
        }
    } catch (Throwable $e) {}

    Response::success([
        'catalog' => ['modules' => $modules],
        'config' => $config,
        'defaults' => array_intersect_key($defaults, array_flip(Scoring::settingKeys())),
        'previewAudit' => $previewAudit,
        'pendingRecalc' => ScoreSync::pending($db),
    ]);
}

if ($method === 'POST') {
    $body = Response::getJsonBody();
    $action = $body['action'] ?? 'save';

    if ($action === 'preview') {
        // Aplicar config propuesta en memoria + recalcular un audit
        $auditId = (string) ($body['auditId'] ?? '');
        $config = (array) ($body['config'] ?? []);
        if ($auditId === '') Response::error(Translator::t('admin_api.common.audit_id_required'), 400);

        try {
            $row = $db->queryOne("SELECT result_json FROM audits WHERE id = ?", [$auditId]);
            if (!$row) Response::error(Translator::t('admin_api.common.audit_not_found'), 404);
            $audit = JsonStore::decode($row['result_json']);
            if (!is_array($audit)) Response::error(Translator::t('admin_api.common.audit_corrupt'), 500);

            // Aplicar el config propuesto en memoria, sin guardarlo.
            $current = Scoring::recalculate($audit);
            $recalc = Scoring::withConfig($config, fn() => Scoring::recalculate($audit));

            Response::success([
                'auditId' => $auditId,
                'previousGlobal' => $current['globalScore'] ?? null,
                'previousLevel' => $current['globalLevel'] ?? null,
                'newGlobal' => $recalc['globalScore'],
                'newLevel' => $recalc['globalLevel'],
                'moduleScores' => array_map(fn($m) => [
                    'id' => $m['id'], 'name' => $m['name'] ?? $m['id'],
                    'score' => $m['score'], 'level' => $m['level'],
                ], $recalc['modules']),
                'totalIssues' => $recalc['totalIssues'] ?? null,
            ]);
        } catch (Throwable $e) {
            Logger::error('scoring preview falló: ' . $e->getMessage());
            Response::error(Translator::t('admin_api.common.failed', ['details' => $e->getMessage()]), 500);
        }
    }

    if ($action === 'save') {
        $config = (array) ($body['config'] ?? []);

        try {
            $db->transaction(function ($db) use ($config) {
                $jsonKeys = ['scoring_disabled_metrics','scoring_disabled_modules','scoring_metric_weights'];
                foreach ($config as $k => $v) {
                    if (!in_array($k, Scoring::settingKeys(), true)) continue;
                    if (in_array($k, $jsonKeys, true)) {
                        $v = json_encode($v, JSON_UNESCAPED_UNICODE);
                    } elseif (is_bool($v)) {
                        $v = $v ? '1' : '0';
                    } else {
                        $v = (string) $v;
                    }
                    $db->setting($k, $v);
                }
            });
            Scoring::resetConfig();
            // Primera tanda ya; si quedan informes, la pantalla llama a
            // action=recalc hasta terminar (y el cron lo remata).
            Response::success(['ok' => true] + ScoreSync::run($db, 3000));
        } catch (Throwable $e) {
            Logger::error('scoring save falló: ' . $e->getMessage());
            Response::error(Translator::t('admin_api.common.failed', ['details' => $e->getMessage()]), 500);
        }
    }

    if ($action === 'recalc') {
        Response::success(ScoreSync::run($db, 5000));
    }

    Response::error(Translator::t('admin_api.common.unknown_action'), 400);
}

Response::error(Translator::t('api.common.method_not_allowed'), 405);
