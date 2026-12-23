<?php
/**
 * Cálculo de scores y niveles de semáforo.
 *
 * Modelo (v3):
 *
 *   1. Cada módulo parte de 100 y cada problema RESTA según su gravedad y su
 *      peso. La resta es multiplicativa (cada problema quita un porcentaje de
 *      lo que queda), así que:
 *        - arreglar cualquier problema siempre sube la nota, nunca se "pierde"
 *          detrás de un tope;
 *        - dos sitios distintos sacan notas distintas;
 *        - la nota no llega a 0 por acumular detalles menores.
 *   2. Rendimiento parte de la nota de PageSpeed (ya es un promedio de LCP,
 *      TBT, CLS…) y las métricas propias restan sobre ella. Si PageSpeed no
 *      respondió, el módulo queda SIN nota: no se inventa.
 *   3. La nota global es el promedio de los módulos con nota, según su peso,
 *      y cada problema crítico resta un poco más sobre el total.
 *   4. Métricas sin nota (`score` null) son informativas o sugerencias: no
 *      cuentan ni para la nota ni para el recuento de problemas.
 *   5. El análisis interno (wp-snapshot) tiene su propia nota y no cambia la
 *      global: el informe público no lo muestra y las dos notas deben coincidir.
 *
 * `finalize()` es el ÚNICO sitio donde se calculan niveles, notas, resúmenes,
 * recuentos y soluciones. Lo usan tanto el escaneo (al guardar) como la lectura
 * (`recalculate()`), por lo que lo guardado y lo mostrado siempre coinciden.
 *
 * Todo configurable desde `settings` (overrides DB) → `defaults.php`.
 */
class Scoring {

    /** Sube al cambiar la fórmula: obliga a recalcular las notas guardadas. */
    public const FORMULA_VERSION = 3;

    /** Módulos con nota propia que no entran en la global. */
    public const INTERNAL_MODULES = ['wp_internal'];

    /**
     * Pérdida máxima (proporción) de UN problema con nota 0 y peso 1, según el
     * nivel de exigencia elegido en /admin/scoring.
     */
    private const STRICTNESS = [
        'soft'   => ['metric' => 0.20, 'critical' => 0.015],
        'normal' => ['metric' => 0.28, 'critical' => 0.025],
        'strict' => ['metric' => 0.38, 'critical' => 0.040],
    ];

    /** Curva de la pérdida: >1 hace que los fallos leves casi no resten. */
    private const LOSS_EXPONENT = 1.6;

    private const JSON_KEYS = ['scoring_disabled_metrics', 'scoring_disabled_modules', 'scoring_metric_weights', 'plans'];

    private static ?array $configCache = null;

    /** Claves de `settings` que afectan a la nota. */
    public static function settingKeys(): array {
        return [
            'threshold_excellent', 'threshold_good', 'threshold_warning',
            'weight_wordpress', 'weight_security', 'weight_performance', 'weight_seo',
            'weight_mobile', 'weight_infrastructure', 'weight_conversion', 'weight_page_health',
            'scoring_strictness',
            'scoring_disabled_metrics', 'scoring_disabled_modules', 'scoring_metric_weights',
        ];
    }

    /**
     * Lee el config de scoring fusionado: settings DB > defaults.php.
     * Se cachea por request porque puede leerse varias veces.
     */
    public static function config(): array {
        if (self::$configCache !== null) return self::$configCache;

        $defaults = require dirname(__DIR__) . '/config/defaults.php';
        $overrides = [];
        try {
            if (class_exists('Database')) {
                $keys = array_merge(self::settingKeys(), [
                    'plans', 'impact_enabled', 'impact_monthly_visits', 'impact_conversion_rate',
                    'impact_avg_ticket', 'impact_currency',
                ]);
                $marks = implode(',', array_fill(0, count($keys), '?'));
                foreach (Database::getInstance()->query("SELECT `key`, value FROM settings WHERE `key` IN ($marks)", $keys) as $row) {
                    $overrides[$row['key']] = $row['value'];
                }
            }
        } catch (Throwable $e) { /* tabla aún no existe en setup */ }

        return self::$configCache = self::mergeConfig($defaults, $overrides);
    }

    /** Fusiona overrides (de la base o propuestos por el admin) sobre los defaults, con sus tipos. */
    public static function mergeConfig(array $defaults, array $overrides): array {
        foreach (self::JSON_KEYS as $k) {
            if (!isset($overrides[$k]) || !is_string($overrides[$k])) continue;
            $decoded = json_decode($overrides[$k], true);
            if (is_array($decoded)) $overrides[$k] = $decoded;
            else unset($overrides[$k]);
        }
        foreach ($overrides as $k => $v) {
            if (str_starts_with($k, 'threshold_')) $overrides[$k] = (int) $v;
            elseif (str_starts_with($k, 'weight_')) $overrides[$k] = max(0.0, (float) $v);
        }
        if (isset($overrides['impact_enabled'])) {
            $overrides['impact_enabled'] = in_array((string) $overrides['impact_enabled'], ['1', 'true', 'yes', 'on'], true);
        }
        // Los pesos por métrica se fusionan (no se reemplazan): así una métrica
        // nueva conserva su peso de fábrica aunque el admin haya guardado antes.
        if (isset($overrides['scoring_metric_weights'])) {
            $overrides['scoring_metric_weights'] = array_merge(
                (array) ($defaults['scoring_metric_weights'] ?? []),
                (array) $overrides['scoring_metric_weights']
            );
        }
        return array_merge($defaults, $overrides);
    }

    /** Usa un config propuesto (vista previa del admin) sin guardarlo. */
    public static function withConfig(array $config, callable $fn): mixed {
        $prev = self::$configCache;
        self::$configCache = self::mergeConfig(require dirname(__DIR__) . '/config/defaults.php', $config);
        try {
            return $fn();
        } finally {
            self::$configCache = $prev;
        }
    }

    /** Reset del cache de config (tests + después de cambiar settings). */
    public static function resetConfig(): void {
        self::$configCache = null;
    }

    /** Huella de la fórmula + configuración: cambia cuando hay que recalcular lo guardado. */
    public static function revision(): string {
        $cfg = self::config();
        $relevant = ['v' => self::FORMULA_VERSION];
        foreach (self::settingKeys() as $k) $relevant[$k] = $cfg[$k] ?? null;
        return substr(sha1((string) json_encode($relevant)), 0, 12);
    }

    /**
     * Determina el nivel de semáforo según el score.
     */
    public static function getLevel(int $score, array $thresholds = []): string {
        $cfg = self::config();
        $excellent = $thresholds['excellent'] ?? $cfg['threshold_excellent'];
        $good = $thresholds['good'] ?? $cfg['threshold_good'];
        $warning = $thresholds['warning'] ?? $cfg['threshold_warning'];

        if ($score >= $excellent) return 'excellent';
        if ($score >= $good) return 'good';
        if ($score >= $warning) return 'warning';
        return 'critical';
    }

    /** ¿La métrica cuenta para la nota? (tiene nota y el admin no la excluyó) */
    private static function counts(array $metric, string $moduleId, array $cfg): bool {
        if (!isset($metric['score'])) return false;
        $id = $metric['id'] ?? '';
        $fullId = $moduleId !== '' ? "$moduleId.$id" : $id;
        return !in_array($fullId, (array) ($cfg['scoring_disabled_metrics'] ?? []), true);
    }

    private static function metricWeight(array $metric, string $moduleId, array $cfg, array $weights = []): float {
        $id = $metric['id'] ?? '';
        $fullId = $moduleId !== '' ? "$moduleId.$id" : $id;
        return max(0.0, (float) ($weights[$id] ?? $cfg['scoring_metric_weights'][$fullId] ?? 1.0));
    }

    private static function strictness(array $cfg): array {
        return self::STRICTNESS[$cfg['scoring_strictness'] ?? 'normal'] ?? self::STRICTNESS['normal'];
    }

    /**
     * Nota global (0–100): promedio ponderado de los módulos con nota, menos un
     * porcentaje por cada problema crítico según su peso.
     */
    public static function calculateGlobalScore(array $modules): int {
        $cfg = self::config();
        $excluded = array_merge((array) ($cfg['scoring_disabled_modules'] ?? []), self::INTERNAL_MODULES);
        $lossPerCritical = self::strictness($cfg)['critical'];

        $totalWeight = 0.0;
        $weightedSum = 0.0;
        $factor = 1.0;

        foreach ($modules as $module) {
            $moduleId = $module['id'] ?? '';
            if (in_array($moduleId, $excluded, true)) continue;
            if (($module['score'] ?? null) === null) continue;

            $weight = (float) ($module['weight'] ?? 0);
            if ($weight <= 0) continue;
            $weightedSum += $module['score'] * $weight;
            $totalWeight += $weight;

            foreach ($module['metrics'] ?? [] as $metric) {
                if (($metric['level'] ?? '') !== 'critical' || !self::counts($metric, $moduleId, $cfg)) continue;
                $factor *= (1 - $lossPerCritical) ** self::metricWeight($metric, $moduleId, $cfg);
            }
        }
        if ($totalWeight <= 0) return 0;
        return self::clamp((int) round($weightedSum / $totalWeight * $factor));
    }

    /**
     * Nota de un módulo (0–100), o null si no hay nada que puntuar.
     */
    public static function calculateModuleScore(array $metrics, array $weights = [], string $moduleId = ''): ?int {
        $cfg = self::config();
        $maxLoss = self::strictness($cfg)['metric'];
        $baseMap = (array) ($cfg['scoring_base_metrics'][$moduleId] ?? []);

        $factor = 1.0;
        $scored = 0;
        $baseSum = 0.0;
        $baseWeight = 0.0;

        foreach ($metrics as $metric) {
            if (!self::counts($metric, $moduleId, $cfg)) continue;
            $score = self::clamp((int) $metric['score']);

            // Métrica base (nota de PageSpeed): es el punto de partida, no resta.
            if (isset($baseMap[$metric['id'] ?? ''])) {
                $baseSum += $score * (float) $baseMap[$metric['id']];
                $baseWeight += (float) $baseMap[$metric['id']];
                continue;
            }
            $w = self::metricWeight($metric, $moduleId, $cfg, $weights);
            if ($w <= 0) continue;
            $scored++;
            $loss = $maxLoss * ((100 - $score) / 100) ** self::LOSS_EXPONENT;
            $factor *= (1 - $loss) ** $w;
        }

        if ($baseMap) {
            if ($baseWeight <= 0) return null; // sin medición no hay nota
            return self::clamp((int) round($baseSum / $baseWeight * $factor));
        }
        return $scored > 0 ? self::clamp((int) round(100 * $factor)) : null;
    }

    /**
     * Cierra un AuditResult: niveles, nota por módulo y global, resúmenes,
     * recuentos, soluciones e impacto. Idempotente.
     */
    public static function finalize(array $audit): array {
        if (empty($audit['modules']) || !is_array($audit['modules'])) return $audit;
        $cfg = self::config();

        foreach ($audit['modules'] as $i => $module) {
            $id = (string) ($module['id'] ?? '');
            $metrics = is_array($module['metrics'] ?? null) ? $module['metrics'] : [];
            $disabled = in_array($id, (array) ($cfg['scoring_disabled_modules'] ?? []), true);
            foreach ($metrics as $j => $metric) {
                if (!$disabled && self::counts($metric, $id, $cfg)) {
                    $metrics[$j]['level'] = self::getLevel((int) $metric['score']);
                } else {
                    $metrics[$j]['level'] = 'info';
                }
            }
            $module['metrics'] = $metrics;
            if (isset($cfg["weight_$id"])) $module['weight'] = (float) $cfg["weight_$id"];

            // Un módulo que falló o no aplica conserva su mensaje original.
            $score = self::calculateModuleScore($metrics, [], $id);
            $module['score'] = $score;
            $module['level'] = $score === null ? 'unknown' : self::getLevel($score);
            $summary = (string) ($module['summary'] ?? '');
            if ($score !== null) {
                $module['summary'] = preg_replace('~\b\d{1,3}(?=/100)~', (string) $score, $summary, 1) ?? $summary;
            } elseif (preg_match('~\b\d{0,3}/100~', $summary)) {
                $module['summary'] = Translator::t(!empty($cfg['scoring_base_metrics'][$id]) ? 'scoring.module.not_measured' : 'scoring.module.no_score');
            }
            $audit['modules'][$i] = $module;
        }

        $audit['globalScore'] = self::calculateGlobalScore($audit['modules']);
        $audit['globalLevel'] = self::getLevel($audit['globalScore']);
        $audit['totalIssues'] = self::countIssues($audit['modules']);
        $audit['solutionMap'] = self::generateSolutionMap($audit['modules']);
        $audit['economicImpact'] = self::calculateEconomicImpact($audit['modules']);
        return $audit;
    }

    /**
     * Recalcula un AuditResult ya guardado con la config ACTUAL. No persiste:
     * de poner al día las columnas del listado se encarga ScoreSync.
     */
    public static function recalculate(array $audit): array {
        return self::finalize($audit);
    }

    /** Limita un score entre 0 y 100. */
    public static function clamp(int $score): int {
        return max(0, min(100, $score));
    }

    /** Crea un resultado de métrica estandarizado. */
    public static function createMetric(
        string $id,
        string $name,
        mixed $value,
        string $displayValue,
        int|null $score,
        string $description,
        string $recommendation,
        string $imaginaSolution,
        array $details = []
    ): array {
        if ($score !== null) {
            $score = self::clamp($score);
        }
        return [
            'id' => $id,
            'name' => $name,
            'value' => $value,
            'displayValue' => $displayValue,
            'score' => $score,
            'level' => $score !== null ? self::getLevel($score) : 'info',
            'description' => $description,
            'recommendation' => $recommendation,
            'imaginaSolution' => $imaginaSolution,
            'details' => $details,
        ];
    }

    /** Cuenta issues por nivel (sin el análisis interno, que no es público). */
    public static function countIssues(array $modules): array {
        $counts = ['critical' => 0, 'warning' => 0, 'good' => 0];

        foreach ($modules as $module) {
            if (in_array($module['id'] ?? '', self::INTERNAL_MODULES, true)) continue;
            foreach ($module['metrics'] ?? [] as $metric) {
                $level = $metric['level'] ?? 'unknown';
                if ($level === 'critical') {
                    $counts['critical']++;
                } elseif ($level === 'warning') {
                    $counts['warning']++;
                } elseif ($level === 'good' || $level === 'excellent') {
                    $counts['good']++;
                }
            }
        }

        return $counts;
    }

    /**
     * Mapa problema → solución, ordenado por lo que más conviene arreglar
     * primero (críticos antes que advertencias y, dentro, por impacto en la nota).
     */
    public static function generateSolutionMap(array $modules): array {
        $cfg = self::config();
        $solutions = [];

        foreach ($modules as $module) {
            $moduleId = $module['id'] ?? '';
            foreach ($module['metrics'] ?? [] as $metric) {
                $level = $metric['level'] ?? 'unknown';
                if ($level !== 'critical' && $level !== 'warning') continue;
                $impact = (float) ($module['weight'] ?? 0.1)
                    * max(0.2, self::metricWeight($metric, $moduleId, $cfg))
                    * (100 - (int) ($metric['score'] ?? 50));
                $solutions[] = [
                    'problem' => $metric['name'] . ': ' . $metric['description'],
                    'level' => $level,
                    'solution' => $metric['imaginaSolution'],
                    'includedInPlan' => self::planFor($moduleId, (array) ($cfg['plans'] ?? [])),
                    'moduleId' => $moduleId,
                    'metricId' => $metric['id'] ?? '',
                    'name' => $metric['name'],
                    '_impact' => ($level === 'critical' ? 10000 : 0) + $impact,
                ];
            }
        }
        usort($solutions, fn($a, $b) => $b['_impact'] <=> $a['_impact']);
        return array_map(function ($s) { unset($s['_impact']); return $s; }, $solutions);
    }

    /**
     * Primer plan (en el orden del admin) que cubre el módulo. Los planes pueden
     * declarar `modules`; si ninguno lo hace se usa el reparto de siempre:
     * seguridad y mantenimiento en el primero, el resto en el segundo.
     */
    public static function planFor(string $moduleId, array $plans): string {
        $plans = array_values(array_filter($plans, fn($p) => is_array($p) && ($p['name'] ?? '') !== ''));
        if (!$plans) return '';
        $declared = array_filter($plans, fn($p) => !empty($p['modules']) && is_array($p['modules']));
        if ($declared) {
            foreach ($declared as $p) {
                if (in_array($moduleId, $p['modules'], true)) return (string) $p['name'];
            }
            return '';
        }
        $basic = ['security', 'wordpress', 'page_health', 'wp_internal'];
        return (string) (in_array($moduleId, $basic, true) ? $plans[0]['name'] : ($plans[1]['name'] ?? $plans[0]['name']));
    }

    /**
     * Impacto económico de la velocidad. Solo si hay una medición real del LCP:
     * sin ella devuelve `measured: false` y ninguna cifra. Las suposiciones van
     * en la respuesta para que el informe las muestre y se puedan ajustar.
     */
    public static function calculateEconomicImpact(array $modules): array {
        $cfg = self::config();
        $assumptions = [
            'monthlyVisits' => max(0, (int) ($cfg['impact_monthly_visits'] ?? 3000)),
            'conversionRate' => max(0.0, (float) ($cfg['impact_conversion_rate'] ?? 2)),
            'avgTicket' => max(0.0, (float) ($cfg['impact_avg_ticket'] ?? 50)),
        ];
        $currency = (string) ($cfg['impact_currency'] ?? 'USD') ?: 'USD';
        $result = [
            'measured' => false,
            'enabled' => (bool) ($cfg['impact_enabled'] ?? true),
            'estimatedMonthlyLoss' => 0,
            'currency' => $currency,
            'explanation' => '',
            'loadSeconds' => null,
            'lossPercent' => 0,
            'assumptions' => $assumptions,
        ];

        $lcp = null;
        foreach ($modules as $module) {
            if (($module['id'] ?? '') !== 'performance') continue;
            foreach ($module['metrics'] ?? [] as $metric) {
                if (($metric['id'] ?? '') === 'lcp' && isset($metric['score']) && is_numeric($metric['value'] ?? null)) {
                    $lcp = (float) $metric['value'];
                }
            }
        }
        if ($lcp === null || $lcp <= 0) return $result;

        $seconds = round($lcp / 1000, 1);
        // ~7 % de conversiones por segundo de más; con tope para no exagerar.
        $lossPercent = round(min(50, max(0, $seconds - 2.5) * 7), 1);
        $loss = (int) round(
            $assumptions['monthlyVisits'] * ($assumptions['conversionRate'] / 100) * ($lossPercent / 100) * $assumptions['avgTicket']
        );
        $result['measured'] = true;
        $result['loadSeconds'] = $seconds;
        $result['lossPercent'] = $lossPercent;
        $result['estimatedMonthlyLoss'] = $loss;
        $result['explanation'] = $loss > 0
            ? Translator::t('scoring.economic.explanation.loss', ['seconds' => $seconds, 'loss' => $loss, 'currency' => $currency])
            : Translator::t('scoring.economic.explanation.ok');
        return $result;
    }
}
