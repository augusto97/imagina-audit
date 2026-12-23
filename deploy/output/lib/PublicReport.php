<?php
/**
 * Qué parte de un informe puede ver quien lo pide.
 *
 *   - El análisis interno (wp-snapshot) nunca sale por una ruta pública.
 *   - En modo "gated", sin contacto capturado y sin sesión del admin o del
 *     dueño, solo se entrega el adelanto: notas, niveles y recuentos. El resto
 *     no viaja al navegador, así que no basta con quitar el candado de la
 *     pantalla para leerlo.
 */
class PublicReport {

    /**
     * Problemas que se nombran en el adelanto (solo el título). El widget los
     * enseña antes de pedir los datos de contacto.
     */
    private const TEASER_ISSUES = 5;

    /** Quita el análisis interno y todo lo que salga de él. */
    public static function strip(array $result): array {
        $internal = Scoring::INTERNAL_MODULES;
        $hidden = [];
        foreach ((array) ($result['modules'] ?? []) as $m) {
            if (!in_array($m['id'] ?? '', $internal, true)) continue;
            foreach ((array) ($m['metrics'] ?? []) as $metric) {
                $hidden[] = ($metric['name'] ?? '') . ': ' . ($metric['description'] ?? '');
            }
        }
        $result['modules'] = array_values(array_filter(
            (array) ($result['modules'] ?? []),
            fn($m) => !in_array($m['id'] ?? '', $internal, true)
        ));
        if (isset($result['solutionMap']) && is_array($result['solutionMap'])) {
            // Los informes antiguos no guardan de qué módulo sale cada solución:
            // se reconocen por el texto del problema.
            $result['solutionMap'] = array_values(array_filter(
                $result['solutionMap'],
                fn($s) => !in_array($s['moduleId'] ?? '', $internal, true)
                    && !in_array($s['problem'] ?? '', $hidden, true)
            ));
        }
        unset($result['snapshot'], $result['snapshotData'], $result['waterfall'], $result['extendedPerf']);
        return $result;
    }

    /** ¿Hay sesión del admin o del dueño del informe? */
    public static function isPrivileged(?int $ownerId): bool {
        if (Auth::checkAuth()) return true;
        if ($ownerId === null) return false;
        $user = UserAuth::currentUser();
        return $user !== null && (int) $user['id'] === $ownerId;
    }

    /**
     * Recorta un informe ya calculado según quién lo pide.
     *
     * @param array $row Fila de `audits` (lead_name, lead_email, lead_whatsapp).
     */
    public static function forViewer(array $result, array $row, bool $privileged): array {
        $captured = LeadCapture::isCaptured($row);
        if (!$privileged && !$captured && LeadCapture::isGated()) return self::teaser($result);
        $result = self::strip($result);
        $result['_leadCaptured'] = $captured;
        $result['locked'] = false;
        return $result;
    }

    /**
     * Un informe guardado, listo para enseñar: con la nota y los mensajes de
     * venta de ahora, y todo en el idioma en que se escribió (`lang`).
     */
    public static function open(array $result, ?string $storedLang, array $row, bool $privileged): array {
        $lang = ReportSummary::langOf($result, $storedLang);
        $result = ReportSummary::inLang($lang, fn() => PublicTexts::refreshSales(Scoring::recalculate(self::strip($result)), $lang));
        return ['lang' => $lang] + self::forViewer($result, $row, $privileged);
    }

    /**
     * Adelanto: misma forma que un informe, con el contenido vacío. Se arma con
     * una lista de campos permitidos; un campo nuevo del informe no se filtra.
     */
    public static function teaser(array $result): array {
        $result = self::strip($result);

        $issues = [];
        foreach ($result['modules'] as $i => $m) {
            foreach ((array) ($m['metrics'] ?? []) as $metric) {
                $level = $metric['level'] ?? '';
                if ($level !== 'critical' && $level !== 'warning') continue;
                $issues[] = ['module' => $i, 'level' => $level, 'id' => $metric['id'] ?? '', 'name' => $metric['name'] ?? ''];
            }
        }
        usort($issues, fn($a, $b) => ($a['level'] === 'critical' ? 0 : 1) <=> ($b['level'] === 'critical' ? 0 : 1));
        $issues = array_slice($issues, 0, self::TEASER_ISSUES);

        $modules = [];
        foreach ($result['modules'] as $i => $m) {
            $metrics = [];
            foreach ($issues as $issue) {
                if ($issue['module'] !== $i) continue;
                $metrics[] = [
                    'id' => $issue['id'], 'name' => $issue['name'], 'value' => null, 'displayValue' => '',
                    'score' => null, 'level' => $issue['level'], 'description' => '', 'recommendation' => '',
                    'imaginaSolution' => '', 'details' => new stdClass(),
                ];
            }
            $modules[] = [
                'id' => $m['id'] ?? '', 'name' => $m['name'] ?? '', 'icon' => $m['icon'] ?? '',
                'score' => $m['score'] ?? null, 'level' => $m['level'] ?? 'unknown', 'weight' => $m['weight'] ?? 0,
                'metrics' => $metrics, 'summary' => '', 'salesMessage' => '',
            ];
        }

        return [
            'id' => $result['id'] ?? '',
            'url' => $result['url'] ?? '',
            'domain' => $result['domain'] ?? '',
            'timestamp' => $result['timestamp'] ?? '',
            'scanDurationMs' => $result['scanDurationMs'] ?? 0,
            'globalScore' => $result['globalScore'] ?? 0,
            'globalLevel' => $result['globalLevel'] ?? 'unknown',
            'totalIssues' => $result['totalIssues'] ?? ['critical' => 0, 'warning' => 0, 'good' => 0],
            'isWordPress' => $result['isWordPress'] ?? false,
            'modules' => $modules,
            'economicImpact' => ['estimatedMonthlyLoss' => 0, 'currency' => 'USD', 'explanation' => ''],
            'solutionMap' => [],
            '_leadCaptured' => false,
            'locked' => true,
        ];
    }
}
