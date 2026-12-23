<?php
/**
 * PageSpeed — cliente de Google PageSpeed Insights (API v5).
 *
 * Compartido por PerformanceAnalyzer (auditoría completa) y PerfLab
 * (laboratorio de rendimiento: mediciones repetidas solo de PSI). Antes
 * esta lógica vivía como métodos privados del analyzer; se extrajo tal
 * cual para no duplicar el parseo del waterfall, CrUX, etc.
 */
class PageSpeed {
    public const ENDPOINT = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    /**
     * Resuelve la API key de Google PageSpeed (env primero, luego DB)
     */
    public static function resolveApiKey(): string {
        $apiKey = env('GOOGLE_PAGESPEED_API_KEY', '');
        if (!empty($apiKey)) return $apiKey;

        try {
            $db = Database::getInstance();
            $row = $db->queryOne("SELECT value FROM settings WHERE `key` = 'google_pagespeed_api_key'");
            if ($row && !empty($row['value'])) {
                return $row['value'];
            }
        } catch (Throwable $e) {
            // Continuar sin key
        }
        return '';
    }

    /**
     * Construye la URL del endpoint de PageSpeed Insights para una estrategia.
     */
    public static function buildUrl(string $url, string $strategy, string $apiKey = '', string $locale = 'es'): string {
        $params = [
            'url' => $url,
            'category' => 'performance',
            'strategy' => $strategy,
            'locale' => $locale,
        ];
        if (!empty($apiKey)) {
            $params['key'] = $apiKey;
        }
        return self::ENDPOINT . '?' . http_build_query($params);
    }

    /**
     * Parsea la respuesta cruda de PageSpeed en el formato interno.
     */
    public static function parse(array $response, string $strategy, string $url): array {
        $result = [
            'score' => null,
            'fcp' => null,
            'lcp' => null,
            'cls' => null,
            'tti' => null,
            'tbt' => null,
            'si' => null,
            'ttfb' => null,
            'observed' => ['ttfb' => null, 'fcp' => null, 'lcp' => null, 'dcl' => null, 'load' => null],
        ];

        if (empty($response) || ($response['statusCode'] ?? 0) !== 200) {
            Logger::warning("PageSpeed API ($strategy) falló", [
                'status' => $response['statusCode'] ?? 0,
                'url' => $url,
            ]);
            return $result;
        }

        $data = json_decode($response['body'] ?? '', true);
        if ($data === null) {
            return $result;
        }

        // Score principal
        $result['score'] = isset($data['lighthouseResult']['categories']['performance']['score'])
            ? (int) round($data['lighthouseResult']['categories']['performance']['score'] * 100)
            : null;

        // Métricas individuales
        $audits = $data['lighthouseResult']['audits'] ?? [];

        $result['fcp'] = $audits['first-contentful-paint']['numericValue'] ?? null;
        $result['lcp'] = $audits['largest-contentful-paint']['numericValue'] ?? null;
        $result['cls'] = $audits['cumulative-layout-shift']['numericValue'] ?? null;
        $result['tti'] = $audits['interactive']['numericValue'] ?? null;
        $result['tbt'] = $audits['total-blocking-time']['numericValue'] ?? null;
        $result['si'] = $audits['speed-index']['numericValue'] ?? null;
        $result['ttfb'] = $audits['server-response-time']['numericValue'] ?? null;

        $result['opportunities'] = self::opportunities($audits);
        $result['networkRequests'] = self::networkRequests($audits);
        $result['observed'] = self::observed($data['lighthouseResult'] ?? [], $result['networkRequests']);

        // CrUX data (real-user metrics from Chrome User Experience Report)
        // Con pocas visitas a esa página Google responde con los datos de todo el
        // dominio (origin_fallback): hay que decirlo, no son de la página.
        $crux = $data['loadingExperience'] ?? [];
        $scope = !empty($crux['origin_fallback']) ? 'origin' : 'page';
        if (empty($crux['metrics'])) {
            $crux = $data['originLoadingExperience'] ?? [];
            $scope = 'origin';
        }
        if (!empty($crux['metrics'])) {
            $result['crux'] = [
                'overallCategory' => $crux['overall_category'] ?? null,
                'scope' => $scope,
                'metrics' => [],
            ];
            $cruxMetricNames = [
                'LARGEST_CONTENTFUL_PAINT_MS' => 'LCP',
                'INTERACTION_TO_NEXT_PAINT' => 'INP',
                'CUMULATIVE_LAYOUT_SHIFT_SCORE' => 'CLS',
                'FIRST_CONTENTFUL_PAINT_MS' => 'FCP',
                'EXPERIMENTAL_TIME_TO_FIRST_BYTE' => 'TTFB',
            ];
            foreach ($cruxMetricNames as $key => $label) {
                $m = $crux['metrics'][$key] ?? null;
                if ($m) {
                    $result['crux']['metrics'][] = [
                        'id' => $key,
                        'label' => $label,
                        'percentile' => $m['percentile'] ?? null,
                        'category' => $m['category'] ?? null,
                        'distributions' => $m['distributions'] ?? [],
                    ];
                }
            }
        }

        // Resource breakdown (from resource-summary audit)
        $resourceSummary = $audits['resource-summary']['details']['items'] ?? [];
        $result['resourceBreakdown'] = [];
        foreach ($resourceSummary as $item) {
            if (($item['transferSize'] ?? 0) > 0 || ($item['requestCount'] ?? 0) > 0) {
                $result['resourceBreakdown'][] = [
                    'resourceType' => $item['resourceType'] ?? $item['label'] ?? 'Other',
                    'label' => $item['label'] ?? $item['resourceType'] ?? 'Other',
                    'requestCount' => (int)($item['requestCount'] ?? 0),
                    'transferSize' => (int)($item['transferSize'] ?? 0),
                ];
            }
        }

        $lcpNode = self::lcpNode($audits);
        if ($lcpNode !== null) $result['lcpElement'] = self::describeNode($lcpNode);
        $result['clsElements'] = self::shiftedElements($audits);

        // Main thread work breakdown
        $mainThread = $audits['mainthread-work-breakdown']['details']['items'] ?? [];
        $result['mainThreadWork'] = [];
        foreach (array_slice($mainThread, 0, 8) as $item) {
            $result['mainThreadWork'][] = [
                'group' => $item['groupLabel'] ?? $item['group'] ?? '',
                'duration' => round($item['duration'] ?? 0),
            ];
        }

        // All Lighthouse audits with scores (for Structure tab)
        $result['lighthouseAudits'] = [];
        $auditCategories = [
            'performance' => $data['lighthouseResult']['categories']['performance']['auditRefs'] ?? [],
        ];
        foreach ($auditCategories['performance'] as $ref) {
            $auditId = $ref['id'] ?? '';
            $audit = $audits[$auditId] ?? null;
            if (!$audit || !isset($audit['score'])) continue;
            $score = $audit['score'];
            // Skip informational audits (score = null) and perfect scores unless they have details
            $impact = 'none';
            if ($score === null) $impact = 'info';
            elseif ($score < 0.5) $impact = 'high';
            elseif ($score < 0.9) $impact = 'medium';
            elseif ($score < 1) $impact = 'low';

            $result['lighthouseAudits'][] = [
                'id' => $auditId,
                'title' => $audit['title'] ?? $auditId,
                'description' => $audit['description'] ?? '',
                'score' => $score,
                'impact' => $impact,
                'displayValue' => $audit['displayValue'] ?? '',
                'metricSavings' => $audit['metricSavings'] ?? [],
                'group' => $ref['group'] ?? '',
                'weight' => $ref['weight'] ?? 0,
            ];
        }
        // Sort by impact: high first, then medium, low, none
        usort($result['lighthouseAudits'], function ($a, $b) {
            $order = ['high' => 0, 'medium' => 1, 'low' => 2, 'info' => 3, 'none' => 4];
            return ($order[$a['impact']] ?? 5) - ($order[$b['impact']] ?? 5);
        });

        return $result;
    }

    /**
     * Auditorías clásicas → la "insight" que las reemplazó en Lighthouse 13. Si
     * vienen las dos hablan de lo mismo: se conserva la insight.
     */
    private const REPLACED_BY_INSIGHT = [
        'render-blocking-resources' => 'render-blocking-insight',
        'uses-optimized-images' => 'image-delivery-insight',
        'uses-responsive-images' => 'image-delivery-insight',
        'efficiently-encode-images' => 'image-delivery-insight',
        'modern-image-formats' => 'image-delivery-insight',
        'uses-text-compression' => 'document-latency-insight',
        'redirects' => 'document-latency-insight',
        'server-response-time' => 'document-latency-insight',
        'uses-long-cache-ttl' => 'cache-insight',
        'dom-size' => 'dom-size-insight',
        'uses-rel-preconnect' => 'network-dependency-tree-insight',
        'third-party-summary' => 'third-parties-insight',
    ];

    /** Oportunidades que siguen igual en todas las versiones. */
    private const CLASSIC_OPPORTUNITIES = [
        'unused-javascript', 'unused-css-rules', 'unminified-javascript', 'unminified-css',
        'offscreen-images', 'total-byte-weight',
    ];

    /** Oportunidades de mejora, de mayor a menor ahorro. */
    private static function opportunities(array $audits): array {
        $pending = function (string $id) use ($audits): bool {
            $score = $audits[$id]['score'] ?? null;
            return is_numeric($score) && $score < 1;
        };
        $ids = array_filter(array_keys($audits), fn($id) => str_ends_with((string) $id, '-insight') && $pending($id));
        foreach (self::REPLACED_BY_INSIGHT as $classic => $insight) {
            // Una insight aprobada también manda: ya midió lo mismo y no hay problema.
            if ($pending($classic) && !is_numeric($audits[$insight]['score'] ?? null)) $ids[] = $classic;
        }
        foreach (self::CLASSIC_OPPORTUNITIES as $classic) {
            if ($pending($classic)) $ids[] = $classic;
        }

        $opportunities = [];
        foreach ($ids as $id) {
            $opportunities[] = [
                'id' => $id,
                'title' => $audits[$id]['title'] ?? $id,
                'displayValue' => $audits[$id]['displayValue'] ?? '',
                'savings' => self::savingsMs($audits[$id]),
            ];
        }
        usort($opportunities, fn($a, $b) => $b['savings'] <=> $a['savings']);
        return $opportunities;
    }

    /** Ahorro estimado en ms: el que declara la auditoría o su efecto en LCP/FCP/TBT. */
    private static function savingsMs(array $audit): int|float {
        $overall = $audit['details']['overallSavingsMs'] ?? null;
        if (is_numeric($overall) && $overall > 0) return $overall;
        $savings = array_intersect_key((array) ($audit['metricSavings'] ?? []), ['LCP' => 1, 'FCP' => 1, 'TBT' => 1]);
        return max(0, 0, ...array_values(array_filter($savings, 'is_numeric')));
    }

    /**
     * Peticiones de la página para el waterfall. Tiempos en ms desde que empezó
     * la primera; `startTime` es cuando el navegador la pidió y `networkStart`
     * cuando salió a la red (la diferencia es espera en cola).
     */
    private static function networkRequests(array $audits): array {
        $requests = [];
        foreach ($audits['network-requests']['details']['items'] ?? [] as $item) {
            $url = $item['url'] ?? '';
            if ($url === '' || str_starts_with($url, 'data:')) continue;

            $networkStart = is_numeric($item['networkRequestTime'] ?? null) ? (float) $item['networkRequestTime'] : null;
            // startTime/endTime en Lighthouse hasta la 9; los otros nombres después.
            // Siempre en ms: antes un inicio menor de 100 se tomaba por segundos y
            // las primeras peticiones acababan al final del gráfico.
            $start = (float) ($item['startTime'] ?? $item['rendererStartTime'] ?? $networkStart ?? 0);
            $end = (float) ($item['endTime'] ?? $item['networkEndTime'] ?? 0);
            if ($start <= 0 && $end <= 0) continue; // sin tiempos reales
            $transferSize = (int) ($item['transferSize'] ?? 0);
            if ($end <= $start) $end = $start + max(5, $transferSize / 50);

            $requests[] = [
                'url' => $url,
                'resourceType' => $item['resourceType'] ?? 'Other',
                'startTime' => round($start, 1),
                'networkStart' => $networkStart !== null ? round($networkStart, 1) : null,
                'endTime' => round($end, 1),
                'transferSize' => $transferSize,
                'resourceSize' => (int) ($item['resourceSize'] ?? 0),
                'statusCode' => (int) ($item['statusCode'] ?? 0),
                'mimeType' => $item['mimeType'] ?? '',
                'protocol' => $item['protocol'] ?? '',
                'priority' => (string) ($item['priority'] ?? ''),
            ];
        }
        return $requests;
    }

    /**
     * Momentos medidos de verdad durante la carga. Las métricas principales
     * pueden ser simuladas (red lenta estimada) y no coinciden con los tiempos
     * del waterfall; estas sí.
     */
    private static function observed(array $lighthouse, array $requests): array {
        $audits = $lighthouse['audits'] ?? [];
        $metrics = $audits['metrics']['details']['items'][0] ?? [];
        $read = fn(string $key) => is_numeric($metrics[$key] ?? null) ? round((float) $metrics[$key], 1) : null;
        return [
            'ttfb' => self::observedTtfb($lighthouse, $audits, $requests),
            'fcp' => $read('observedFirstContentfulPaint'),
            'lcp' => $read('observedLargestContentfulPaint'),
            'dcl' => $read('observedDomContentLoaded'),
            'load' => $read('observedLoad'),
        ];
    }

    private static function observedTtfb(array $lighthouse, array $audits, array $requests): ?float {
        // `timeToFirstByte` de "metrics" es simulado; el desglose del LCP es medido.
        foreach (self::rows($audits['lcp-breakdown-insight'] ?? []) as $row) {
            if (($row['subpart'] ?? '') === 'timeToFirstByte' && is_numeric($row['duration'] ?? null)) return round((float) $row['duration'], 1);
        }
        // Si no viene: salida a la red del documento + respuesta del servidor.
        $response = $audits['server-response-time']['numericValue'] ?? null;
        $main = $lighthouse['mainDocumentUrl'] ?? $lighthouse['finalUrl'] ?? '';
        if (!is_numeric($response)) return null;
        foreach ($requests as $request) {
            if ($request['url'] !== $main || $request['networkStart'] === null) continue;
            return round(min($request['networkStart'] + (float) $response, $request['endTime']), 1);
        }
        return null;
    }

    /** Filas de una auditoría, venga como tabla o como lista de tablas. */
    private static function rows(array $audit): array {
        $rows = [];
        foreach ($audit['details']['items'] ?? [] as $item) {
            if (!is_array($item)) continue;
            if (($item['type'] ?? '') === 'table') array_push($rows, ...array_values($item['items'] ?? []));
            else $rows[] = $item;
        }
        return array_values(array_filter($rows, 'is_array'));
    }

    /** Elemento que marca el LCP, en Lighthouse 13 y anteriores. */
    private static function lcpNode(array $audits): ?array {
        foreach (['lcp-breakdown-insight', 'lcp-discovery-insight', 'largest-contentful-paint-element'] as $id) {
            foreach (self::rows($audits[$id] ?? []) as $row) {
                $node = ($row['type'] ?? '') === 'node' ? $row : ($row['node'] ?? null);
                if (is_array($node) && ($node['selector'] ?? '') !== '') return $node;
            }
        }
        return null;
    }

    /** Elementos que más se movieron al cargar (máximo 5, sin repetir). */
    private static function shiftedElements(array $audits): array {
        foreach (['cls-culprits-insight', 'layout-shifts', 'layout-shift-elements'] as $id) {
            $elements = [];
            foreach (self::rows($audits[$id] ?? []) as $row) {
                $node = $row['node'] ?? null;
                // La primera fila de la insight es el total, no un elemento.
                if (!is_array($node) || ($node['selector'] ?? '') === '') continue;
                $key = $node['path'] ?? $node['selector'];
                $elements[$key] ??= self::describeNode($node) + ['score' => 0];
                $elements[$key]['score'] += (float) ($row['score'] ?? 0);
            }
            if (!$elements) continue;
            usort($elements, fn($a, $b) => $b['score'] <=> $a['score']);
            return array_slice($elements, 0, 5);
        }
        return [];
    }

    private static function describeNode(array $node): array {
        return [
            'selector' => $node['selector'] ?? '',
            'snippet' => $node['snippet'] ?? '',
            'nodeLabel' => $node['nodeLabel'] ?? '',
        ];
    }

    /**
     * Mensaje de error legible de una respuesta fallida de PSI, o null si
     * la respuesta es válida. PSI devuelve {error:{code,message}} en 4xx/5xx
     * (cuota agotada, URL que Lighthouse no pudo cargar, etc.).
     */
    public static function errorMessage(array $response): ?string {
        $status = (int) ($response['statusCode'] ?? 0);
        if ($status === 200) return null;
        if ($status === 0) return 'timeout';
        $data = json_decode($response['body'] ?? '', true);
        $msg = is_array($data) ? ($data['error']['message'] ?? '') : '';
        $msg = trim(strip_tags((string) $msg));
        if (mb_strlen($msg) > 400) $msg = mb_substr($msg, 0, 400) . '…';
        return $msg !== '' ? "HTTP $status: $msg" : "HTTP $status";
    }
}
