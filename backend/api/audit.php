<?php
/**
 * POST /api/audit — Arranca una auditoría (con control de concurrencia).
 *
 * Flujo:
 *   1. Valida URL, rate limit, consulta cache.
 *   2. Si hay cache <24h → 200 con el AuditResult (camino rápido, sin cola).
 *   3. Reserva un auditId.
 *   4. QueueManager::enqueueOrStart():
 *      - Si hay slot libre (jobs 'running' < audit_max_concurrent):
 *        marca 'running' y responde 202 con { queued: false, auditId }.
 *      - Si no: encola como 'queued' y responde 202 con
 *        { queued: true, auditId, position, totalInQueue }.
 *   5. Cierra HTTP con fastcgi_finish_request().
 *   6. Solo si obtuvo slot 'running': ejecuta el audit. Al terminar,
 *      llama a QueueManager::drain() para procesar los siguientes
 *      de la cola hasta que no queden slots o se acabe el tiempo PHP.
 *      Los requests 'queued' simplemente salen — serán procesados por
 *      el request que libere el slot.
 */
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

// Sin set_time_limit grande — esta request solo encola y responde.
// El scan real corre en un worker separado (drain-queue.php).
ini_set('memory_limit', '128M');

$body = Response::getJsonBody();
$url = is_string($body['url'] ?? null) ? trim($body['url']) : '';
if ($url === '') {
    Response::error(Translator::t('api.audit.url_required'));
}
try {
    $url = UrlValidator::validate($url);
} catch (InvalidArgumentException $e) {
    Response::error($e->getMessage());
}

// Idioma activo — determina las traducciones del resultado. Se guarda en
// `audits.lang` para que el cache respete el idioma (pedir la misma URL en
// otro idioma dispara un audit nuevo).
$lang = is_string($body['lang'] ?? null) ? strtolower(substr(trim($body['lang']), 0, 2)) : '';
if (!in_array($lang, Translator::supported(), true)) {
    $lang = Translator::DEFAULT_LANG;
}
Translator::setLang($lang);

$ip = RateLimiter::ip();
$lead = LeadCapture::clean($body);
if ($lead['leadEmail'] !== '' && !LeadCapture::validEmail($lead['leadEmail'])) {
    Response::error(Translator::t('api.lead.email_invalid'), 400);
}

// Detectar quién dispara el audit: admin, user logged-in, o anónimo.
// Cada uno tiene su propia regla de throttle (abajo).
$isAdmin = Auth::checkAuth();
$authUser = !$isAdmin ? UserAuth::currentUser() : null;

// Con la vista previa activa, un contacto incompleto no puede abrir el informe:
// se ignora, y el visitante lo deja en el formulario que sí lo comprueba.
if (!$isAdmin && !$authUser && LeadCapture::hasData($lead) && LeadCapture::isGated() && LeadCapture::missing($lead) !== null) {
    $lead = LeadCapture::clean([]);
}

// Una vez leídos los datos de sesión, la liberamos. Si NO la cerramos
// aquí, el lock de sesión se mantiene durante todo el procesamiento de
// esta request (cache lookup, queue insert, response) y, peor todavía
// pre-queue-only, durante todo el scan inline — bloqueando cualquier
// otra request del mismo browser (admin/dashboard, navegación, etc.).
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// Resolver parámetros de cuota / rate-limit sin aplicarlos todavía —
// los aplicamos después del cache lookup, porque los cache hits no
// consumen cuota ni slots de IP (son gratis: no corren scan).
$maxPerHour = (int) env('RATE_LIMIT_MAX_PER_HOUR', '10');
try {
    $row = Database::getInstance()->queryOne("SELECT value FROM settings WHERE `key` = 'rate_limit_max_per_hour'");
    if ($row && is_numeric($row['value'])) $maxPerHour = (int) $row['value'];
} catch (Throwable $e) {}

// Early-fail: si el user no tiene plan asignado no puede auditar (ni
// cacheado tiene sentido porque no hay contexto donde registrarlo).
if ($authUser) {
    $plan = $authUser['plan'];
    if (!$plan) {
        Response::error(Translator::t('user_api.quota.no_plan'), 403);
    }
}

// Detectar proyecto matchable ANTES del cache lookup — lo necesitamos
// tanto para el flujo fresco como para atar un audit cacheado al proyecto
// si hacía falta. Model A: match por URL exacta normalizada.
$projectId = null;
if ($authUser) {
    $projectId = Project::findMatchingProject(Database::getInstance(), (int) $authUser['id'], $url);
}

// Cache lookup
$forceRefresh = !empty($body['forceRefresh']);
$cacheTtl = (int) env('CACHE_TTL_SECONDS', '86400');
try {
    $row = Database::getInstance()->queryOne("SELECT value FROM settings WHERE `key` = 'cache_ttl_seconds'");
    if ($row && is_numeric($row['value'])) $cacheTtl = (int) $row['value'];
} catch (Throwable $e) {}

$userId = $authUser ? (int) $authUser['id'] : null;
$cached = null;
$result = null;
try {
    if (!$forceRefresh) {
        $db = Database::getInstance();
        $cached = AuditCache::find($db, $url, $lang, $cacheTtl, $isAdmin, $userId);
        $result = $cached ? JsonStore::decode($cached['result_json']) : null;
    }
} catch (Throwable $e) {
    Logger::error('Error consultando cache: ' . $e->getMessage());
    $cached = null;
}

if ($cached && is_array($result)) {
    try {
        $row = AuditCache::ownRow($db, $cached, $lead, $isAdmin, $userId, $ip);
        $newLead = false;
        if ($row === null) {
            // Copiar es barato pero escribe en la base: también tiene límite.
            if (!$isAdmin && $userId === null && !RateLimiter::allow('audit-copy', $ip, max(20, $maxPerHour * 2))) {
                Response::error(Translator::t('api.audit.rate_limit'), 429);
            }
            $auditId = AuditCache::copy($db, $cached, $result, $lead, $userId, $projectId, $ip);
            $newLead = LeadCapture::hasData($lead);
        } else {
            $auditId = $row['id'];
            if (LeadCapture::hasData($lead)) $newLead = LeadCapture::store($db, $auditId, $lead);
        }

        // Informe de un usuario: queda en su proyecto, con la lista de tareas al día.
        if ($userId !== null && $projectId !== null && ($row === null || $row['project_id'] === null)) {
            $db->execute("UPDATE audits SET project_id = ? WHERE id = ? AND user_id = ?", [$projectId, $auditId, $userId]);
            try {
                Project::reconcileChecklist($db, $projectId, Project::flattenMetrics($result));
            } catch (Throwable $e) {
                Logger::warning('reconcileChecklist post-cache falló: ' . $e->getMessage());
            }
        }

        $contact = $db->queryOne("SELECT lead_name, lead_email, lead_whatsapp FROM audits WHERE id = ?", [$auditId]) ?? [];
        $result['id'] = $auditId;
        Response::sendAndContinue([
            'cached' => true,
            'auditId' => $auditId,
            'result' => PublicReport::open($result, $lang, $contact, $isAdmin || $userId !== null),
        ]);
    } catch (Throwable $e) {
        Logger::error('Error sirviendo un informe de la caché: ' . $e->getMessage());
        Response::error(Translator::t('api.audit.fetch_error'), 500);
    }

    if ($newLead) LeadNotifier::captured($auditId, $lead, $isAdmin ? 'admin' : ($userId !== null ? 'user' : 'public'));
    exit;
}

// A partir de acá, sabemos que es cache miss y vamos a correr scan fresco.
// Aplicamos throttle:
//   - user: cuota mensual (free quota >= 1 o plan ilimitado)
//   - anon: IP rate-limit, y consumimos un slot
//   - admin: sin límites
try {
    if ($authUser) {
        $plan = $authUser['plan']; // ya validamos que existe arriba
        $quota = UserAuth::quota($authUser['id'], (int) $plan['monthlyLimit']);
        if (!$quota['unlimited'] && $quota['remaining'] !== null && $quota['remaining'] <= 0) {
            Response::error(Translator::t('user_api.quota.exceeded', [
                'used'  => $quota['used'],
                'limit' => $quota['limit'],
            ]), 429);
        }
        // Se anota antes de contar: varias peticiones a la vez no pasan todas.
        if (UserAuth::pendingAuditCount((int) $authUser['id']) >= UserAuth::MAX_PENDING
            || !RateLimiter::allow('audit-user', "user:{$authUser['id']}", min(UserAuth::MAX_PENDING, $quota['remaining'] ?? PHP_INT_MAX), 10)) {
            Response::error(Translator::t('user_api.quota.pending', ['max' => UserAuth::MAX_PENDING]), 429);
        }
    } elseif (!$isAdmin && !RateLimiter::allow('audit', $ip, $maxPerHour)) {
        Response::error(Translator::t('api.audit.rate_limit'), 429);
    }
} catch (Throwable $e) {
    // Sin poder contar no se deja pasar: si no, un fallo quitaba todos los límites.
    Logger::error('Error aplicando throttle: ' . $e->getMessage());
    Response::error(Translator::t('api.common.internal_error'), 503);
}

// Circuit breaker: si esta URL acaba de fallar, devolvemos el mismo error
// sin reprocesar. Evita loops de retry y ahorra cuota de APIs externas.
$recentError = QueueManager::findRecentFailure($url);
if ($recentError !== null && !$forceRefresh) {
    Response::error($recentError, 422);
}

// Encolar o ejecutar directo
$auditId = AuditOrchestrator::generateUuid();

// $projectId ya se calculó arriba (antes del cache lookup) para que el
// flujo cacheado también pudiera atar el audit al proyecto.

$leadData = [
    ...$lead,
    // userId y projectId se persisten en audits.* para que el histórico,
    // cuota mensual y timeline del proyecto sean exactos tanto si el audit
    // corre inline como si fue procesado por el drain worker.
    'userId' => $authUser ? $authUser['id'] : null,
    'projectId' => $projectId,
    // El worker no conoce el lang activo del request original (drain-queue
    // corre en CLI o vía HTTP kick sin Accept-Language relevante). Lo
    // persistimos aquí para que processJob() pueda restaurarlo antes de
    // correr los analyzers — si no, todas las cadenas del result_json
    // salen en DEFAULT_LANG y el resumen acaba en inglés aunque el user
    // pidió el audit en español.
    'lang' => $lang,
    'origin' => $isAdmin ? 'admin' : ($authUser ? 'user' : 'public'),
];

// Arquitectura queue-only: SIEMPRE encolamos, nunca corremos el scan
// inline en este worker web. El scan vive en drain-queue.php (cron +
// kick async), lo que libera el worker que atendió /audit en
// milisegundos. Beneficios:
//   - Admin / dashboard / cualquier otra navegación NO compite por
//     workers PHP-FPM ni por sesión PHP con un scan de 30-45s.
//   - Si el host es estrecho (1-2 workers) el panel sigue responsive.
//   - El scan tiene su propio tiempo / memoria / progreso aislado.
$slot = QueueManager::enqueue($auditId, $url, $leadData, $ip);
AuditProgress::queued($auditId, $slot['position'], QueueManager::queuedCount());

Response::sendAndContinue([
    'cached' => false,
    'auditId' => $auditId,
    'queued' => true,
    'position' => $slot['position'],
    'totalInQueue' => QueueManager::queuedCount(),
], 202);

// Kick async al drain — fire-and-forget. Si shell_exec está disponible
// arranca un PHP CLI en background; si no, hace un curl HTTP con timeout
// muy bajo (el server-side script mantiene la ejecución gracias a
// ignore_user_abort). En el peor caso, el cron drena en <1 minuto.
QueueManager::kickDrain();
