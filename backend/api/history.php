<?php
/**
 * GET /api/history.php?domain=ejemplo.com&audit=ID — Historial de auditorías de un dominio.
 * Un visitante necesita `audit`: solo con el dominio, cualquiera podría ir
 * probando una lista y saber con qué sitios trabaja la agencia. Con `audit`, el historial termina en ese informe: si no, la nota «actual» podía
 * ser la de otro análisis (los de vigilancia y las copias no se listan).
 */
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

$domain = is_string($_GET['domain'] ?? null) ? trim($_GET['domain']) : '';
if ($domain === '') {
    Response::error(Translator::t('api.history.domain_required'));
}

try {
    $db = Database::getInstance();
    ScoreSync::tick();
    // El alcance depende de la sesión:
    //   - admin → todos los análisis del dominio
    //   - usuario → solo los suyos
    //   - anónimo → solo los anónimos, y sin `id`: con él, cualquiera podría
    //     leer el informe completo que otra persona pidió
    // Las copias servidas desde la caché no cuentan: son el mismo análisis.
    $isAdmin = Auth::checkAuth();
    $user = $isAdmin ? null : UserAuth::currentUser();
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

    $auditId = is_string($_GET['audit'] ?? null) ? $_GET['audit'] : '';
    $current = $auditId === '' ? null
        : $db->queryOne('SELECT id, created_at FROM audits WHERE id = ? AND domain = ? AND is_deleted = 0', [$auditId, $domain]);

    if (!$isAdmin && !$user) {
        if (!RateLimiter::allow('history', RateLimiter::ip(), 60)) {
            Response::error(Translator::t('api.audit.rate_limit'), 429);
        }
        if (!$current) Response::success(['domain' => $domain, 'totalAudits' => 0, 'history' => [], 'trend' => 'insufficient_data']);
    }

    $scope = '';
    $params = [$domain];
    if ($user) {
        // Aquí sí entran sus copias: es como se guarda un resultado de la caché.
        $scope = ' AND user_id = ?';
        $params[] = (int) $user['id'];
    } elseif (!$isAdmin) {
        // Las revisiones de vigilancia son del trabajo de la agencia con su cliente.
        $scope = ' AND user_id IS NULL AND was_private = 0 AND source_audit_id IS NULL AND monitor_id IS NULL';
    } else {
        $scope = ' AND source_audit_id IS NULL';
    }
    if ($current) {
        // El propio informe siempre entra; de los demás, solo los anteriores.
        // La copia y su original son el mismo análisis: se queda el informe abierto.
        $scope = " AND (id = ? OR (created_at <= ? AND id <> COALESCE((SELECT c.source_audit_id FROM audits c WHERE c.id = ?), '')$scope))";
        array_splice($params, 1, 0, [$current['id'], $current['created_at'], $current['id']]);
    }
    $rows = $db->query(
        "SELECT id, global_score, global_level, result_json, created_at FROM audits
         WHERE domain = ? AND is_deleted = 0$scope ORDER BY created_at DESC LIMIT 12",
        $params
    );

    $history = [];
    foreach ($rows as $row) {
        $result = JsonStore::decode($row['result_json']);
        $result = Scoring::recalculate(PublicReport::strip(is_array($result) ? $result : []));
        $entry = [
            'globalScore' => (int) ($result['globalScore'] ?? $row['global_score']),
            'globalLevel' => $result['globalLevel'] ?? $row['global_level'],
            'moduleScores' => (object) array_column($result['modules'] ?? [], 'score', 'id'),
            'createdAt' => $row['created_at'],
        ];
        if ($isAdmin || $user) $entry = ['id' => $row['id']] + $entry;
        $history[] = $entry;
    }

    // Calcular tendencia
    $trend = 'insufficient_data';
    if (count($history) >= 2) {
        $diff = $history[0]['globalScore'] - $history[1]['globalScore'];
        if ($diff > 5) $trend = 'improving';
        elseif ($diff < -5) $trend = 'declining';
        else $trend = 'stable';
    }

    Response::success([
        'domain' => $domain,
        'totalAudits' => count($history),
        'history' => $history,
        'trend' => $trend,
    ]);
} catch (Throwable $e) {
    Logger::error('Error en history: ' . $e->getMessage());
    Response::error(Translator::t('api.history.fetch_error'), 500);
}
