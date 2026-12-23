<?php
/**
 * Reporte y lectura del progreso de auditorías en curso.
 *
 * Cada audit que arranca escribe su estado periódicamente (antes de cada
 * analyzer) en el cache de archivos. El endpoint /api/scan-progress.php
 * lee ese estado y el frontend lo sondea para mostrar progreso real.
 *
 * TTL corto (10 min) — una vez que el audit termina se guarda el resultado
 * en la tabla `audits` y este progreso ya no hace falta.
 */

class AuditProgress {
    private const TTL_SECONDS = 600;

    /** Pasos del análisis, en orden. El texto de cada uno está en scan.step.* */
    public const STEPS = [
        'init', 'fetch', 'wordpress', 'security', 'performance', 'seo', 'mobile',
        'infrastructure', 'conversion', 'page_health', 'wp_internal', 'techstack', 'compile',
    ];

    /**
     * Actualiza el estado de progreso de un audit.
     *
     * @param string $auditId UUID del audit
     * @param array $state {
     *   status: 'queued' | 'running' | 'completed' | 'failed',
     *   currentStep: key de STEPS,
     *   completedSteps: int,
     *   totalSteps: int,
     *   startedAt: int timestamp,
     *   position?: int,        // solo si status=queued
     *   totalInQueue?: int,    // solo si status=queued
     *   error?: string,        // solo si status=failed (ver QueueManager::errorText)
     * }
     */
    public static function update(string $auditId, array $state): void {
        $cache = new Cache();
        $completed = (int) ($state['completedSteps'] ?? 0);
        $total = max(1, (int) ($state['totalSteps'] ?? count(self::STEPS)));
        $state['progress'] = min(100, (int) round(($completed / $total) * 100));

        $cache->setByName(self::cacheKey($auditId), $state, self::TTL_SECONDS);
    }

    /**
     * Marca el audit como encolado con su posición.
     */
    public static function queued(string $auditId, int $position, int $totalInQueue): void {
        self::update($auditId, [
            'status' => 'queued',
            'currentStep' => 'init',
            'completedSteps' => 0,
            'totalSteps' => count(self::STEPS),
            'startedAt' => time(),
            'position' => $position,
            'totalInQueue' => $totalInQueue,
        ]);
    }

    /**
     * Lee el estado actual. Retorna null si no existe o expiró.
     *
     * Los textos se ponen aquí y no al escribir: quien analiza puede ser el
     * cron, que no sabe en qué idioma está mirando el visitante.
     */
    public static function get(string $auditId): ?array {
        $state = (new Cache())->getByName(self::cacheKey($auditId));
        if (!is_array($state)) return null;
        $step = ($state['status'] ?? '') === 'queued' ? 'queued' : ($state['currentStep'] ?? 'init');
        $state['currentLabel'] = Translator::has("scan.step.$step") ? Translator::t("scan.step.$step") : (string) $step;
        if (isset($state['error'])) $state['error'] = QueueManager::errorText($state['error']);
        return $state;
    }

    /**
     * Marca el audit como completado.
     */
    public static function completed(string $auditId, int $totalSteps): void {
        self::update($auditId, [
            'status' => 'completed',
            'auditId' => $auditId,
            'currentStep' => 'compile',
            'completedSteps' => $totalSteps,
            'totalSteps' => $totalSteps,
            'startedAt' => (int) (self::get($auditId)['startedAt'] ?? time()),
        ]);
    }

    /**
     * Marca el audit como fallido.
     *
     * @param string $error Texto para el visitante, o una clave de
     *                      QueueManager::FAIL_*.
     */
    public static function failed(string $auditId, string $error): void {
        self::update($auditId, [
            'status' => 'failed',
            'currentStep' => 'init',
            'completedSteps' => 0,
            'totalSteps' => count(self::STEPS),
            'startedAt' => (int) (self::get($auditId)['startedAt'] ?? time()),
            'error' => $error,
        ]);
    }

    private static function cacheKey(string $auditId): string {
        return 'progress_' . $auditId;
    }
}
