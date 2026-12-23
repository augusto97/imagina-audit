<?php
/**
 * POST /api/compare.php — Compara 2 sitios lado a lado
 */
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

set_time_limit(240);
ini_set('memory_limit', '256M');

$body = Response::getJsonBody();

// Idioma activo — el resto del backend (audit.php) lo hace; sin esto los
// strings del result_json comparado salen en el default (en) aunque el
// visitante pidió la comparación en español.
$lang = is_string($body['lang'] ?? null) ? strtolower(substr(trim($body['lang']), 0, 2)) : '';
if (!in_array($lang, Translator::supported(), true)) {
    $lang = Translator::getLang();
}
Translator::setLang($lang);

$url1 = is_string($body['url1'] ?? null) ? trim($body['url1']) : '';
$url2 = is_string($body['url2'] ?? null) ? trim($body['url2']) : '';

if ($url1 === '' || $url2 === '') {
    Response::error(Translator::t('api.compare.urls_required'));
}

try {
    $url1 = UrlValidator::validate($url1);
    $url2 = UrlValidator::validate($url2);
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage());
}

// Rate limiting (no aplica si estás logueado como admin)
$ip = RateLimiter::ip();
$maxPerHour = (int) env('RATE_LIMIT_MAX_PER_HOUR', '10');
try {
    $row = Database::getInstance()->queryOne("SELECT value FROM settings WHERE `key` = 'rate_limit_max_per_hour'");
    if ($row && is_numeric($row['value'])) $maxPerHour = (int) $row['value'];
} catch (Throwable $e) { /* usar valor de .env */ }
$isAdmin = Auth::checkAuth();
// Los análisis tardan: sin soltar la sesión, el panel del admin se quedaría
// esperando a que terminen.
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

if (!$isAdmin && !RateLimiter::allow('compare', $ip, $maxPerHour)) {
    Response::error(Translator::t('api.compare.rate_limit'), 429);
}

/** No queda ningún hueco para analizar ahora mismo. */
final class CompareBusy extends RuntimeException {}

/**
 * Obtiene o ejecuta una auditoría para una URL.
 *
 * Un análisis nuevo ocupa un hueco de la cola: sin eso, unas cuantas
 * comparaciones simultáneas saltaban el límite y agotaban el servidor.
 */
function getOrRunAudit(string $url, string $lang, string $ip): array {
    $db = Database::getInstance();
    $cacheTtl = (int) env('CACHE_TTL_SECONDS', '86400');
    $setting = $db->scalar("SELECT value FROM settings WHERE `key` = 'cache_ttl_seconds'");
    if (is_numeric($setting)) $cacheTtl = (int) $setting;

    // Endpoint público: solo análisis anónimos, nunca los de una cuenta.
    $cached = AuditCache::find($db, $url, $lang, $cacheTtl, false, null);
    $result = $cached ? JsonStore::decode($cached['result_json']) : null;
    if (is_array($result)) return $result;

    $recentError = QueueManager::findRecentFailure($url);
    if ($recentError !== null) throw new RuntimeException($recentError);

    $auditId = AuditOrchestrator::generateUuid();
    $data = ['lang' => $lang, 'source' => 'compare'];
    if (!QueueManager::reserveSlot($auditId, $url, $data, $ip)) throw new CompareBusy();

    try {
        $result = (new AuditOrchestrator($url, $data, null, $auditId))->run();
        $result = QueueManager::saveResult($result, $data, $ip);
        QueueManager::markCompleted($auditId);
        return $result;
    } catch (Throwable $e) {
        $known = $e instanceof RuntimeException && !$e instanceof PDOException;
        QueueManager::markFailed($auditId, $known ? $e->getMessage() : 'Error guardando el resultado.');
        throw $e;
    } finally {
        // Mientras esto ocupaba el hueco, la cola no podía avanzar.
        if (QueueManager::queuedCount() > 0) QueueManager::kickDrain();
    }
}

try {
    // Uno detrás de otro: así la comparación ocupa un solo hueco a la vez.
    [$audit1, $audit2] = array_map(
        fn($url) => PublicReport::forViewer(
            Scoring::recalculate(PublicReport::strip(getOrRunAudit($url, $lang, $ip))),
            [],
            $isAdmin
        ),
        [$url1, $url2]
    );
} catch (CompareBusy $e) {
    header('Retry-After: 60');
    Response::error(Translator::t('api.compare.busy'), 503);
} catch (Throwable $e) {
    // Solo los mensajes escritos para el visitante; el resto, al registro.
    $known = $e instanceof RuntimeException && !$e instanceof PDOException;
    if (!$known) Logger::error('Comparación fallida: ' . $e->getMessage());
    Response::error($known
        ? Translator::t('api.compare.runtime_error', ['details' => $e->getMessage()])
        : Translator::t('api.audit.runtime_error'), 422);
}

// El informe puede ser de otra persona: su id abriría el completo.
if (!$isAdmin) unset($audit1['id'], $audit2['id']);

// Generar comparación
$moduleComparison = [];
foreach ($audit1['modules'] as $mod1) {
    $mod2Score = null;
    foreach ($audit2['modules'] as $mod2) {
        if ($mod2['id'] === $mod1['id']) {
            $mod2Score = $mod2['score'];
            break;
        }
    }
    $s1 = $mod1['score'] ?? null;
    $s2 = $mod2Score;
    $moduleComparison[] = [
        'moduleId' => $mod1['id'],
        'moduleName' => $mod1['name'],
        'score1' => $s1,
        'score2' => $s2,
        // Sin nota en uno de los dos (no se pudo medir) no hay ganador.
        'winner' => $s1 === null || $s2 === null || $s1 === $s2 ? 'tie' : ($s1 > $s2 ? 'url1' : 'url2'),
    ];
}

$diff = $audit1['globalScore'] - $audit2['globalScore'];
$winner = $diff > 0 ? 'url1' : ($diff < 0 ? 'url2' : 'tie');

Response::success([
    'audit1' => $audit1,
    'audit2' => $audit2,
    'comparison' => [
        'winner' => $winner,
        'scoreDifference' => abs($diff),
        'moduleComparison' => $moduleComparison,
    ],
]);
