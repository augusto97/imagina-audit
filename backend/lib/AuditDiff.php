<?php
/**
 * Compara dos análisis del mismo sitio: qué se arregló, qué empeoró y cuánto
 * cambió cada área.
 */
final class AuditDiff {

    private const BAD = ['critical' => 2, 'warning' => 1];
    private const OK = ['good', 'excellent'];

    /** Resumen compacto de un informe: sobrevive al borrado del informe. */
    public static function snapshot(array $result): array {
        $modules = [];
        $metrics = [];
        foreach ((array) ($result['modules'] ?? []) as $m) {
            if (in_array($m['id'] ?? '', Scoring::INTERNAL_MODULES, true)) continue;
            $modules[$m['id']] = ['name' => $m['name'] ?? $m['id'], 'score' => $m['score'] ?? null, 'level' => $m['level'] ?? 'unknown'];
            foreach ((array) ($m['metrics'] ?? []) as $x) {
                if (empty($x['id'])) continue;
                $metrics[$x['id']] = [
                    'module' => $m['id'],
                    'name' => (string) ($x['name'] ?? $x['id']),
                    'level' => (string) ($x['level'] ?? 'unknown'),
                    // Sin nota = informativo: no cuenta como problema.
                    'scored' => ($x['score'] ?? null) !== null,
                    'value' => mb_substr((string) ($x['displayValue'] ?? ''), 0, 160),
                ];
            }
        }
        return [
            'score' => (int) ($result['globalScore'] ?? 0),
            'level' => (string) ($result['globalLevel'] ?? 'unknown'),
            'issues' => $result['totalIssues'] ?? ['critical' => 0, 'warning' => 0, 'good' => 0],
            'modules' => $modules,
            'metrics' => $metrics,
            'app' => AppVersion::current(),
        ];
    }

    /**
     * Solo cuentan las comprobaciones medidas en los dos análisis: si antes no
     * existía o no se pudo medir (PageSpeed no respondió), que ahora salga mal
     * no significa que el sitio haya empeorado. `comparable` dice lo mismo de
     * la nota: es falso si cambió la versión de la app o las áreas con nota.
     *
     * @return array{scoreBefore:int, scoreAfter:int, resolved:array, improved:array, appeared:array, worsened:array, pending:array, modules:array, comparable:bool}
     */
    public static function between(array $before, array $after): array {
        $out = ['resolved' => [], 'improved' => [], 'appeared' => [], 'worsened' => [], 'pending' => []];
        foreach ($after['metrics'] as $id => $now) {
            $prev = $before['metrics'][$id] ?? null;
            $nowBad = $now['scored'] ? (self::BAD[$now['level']] ?? 0) : 0;
            $item = ['id' => $id, 'module' => $now['module'], 'name' => $now['name'], 'level' => $now['level'], 'value' => $now['value']];
            if ($prev === null || !$prev['scored']) {
                if ($nowBad) $out['pending'][] = $item;
                continue;
            }
            $prevBad = self::BAD[$prev['level']] ?? 0;
            $item['before'] = ['level' => $prev['level'], 'value' => $prev['value']];
            if ($prevBad && !$nowBad && in_array($now['level'], self::OK, true)) $out['resolved'][] = $item;
            elseif (!$prevBad && $nowBad) $out['appeared'][] = $item;
            elseif ($nowBad > $prevBad) $out['worsened'][] = $item;
            elseif ($nowBad && $nowBad < $prevBad) $out['improved'][] = $item;
            elseif ($nowBad) $out['pending'][] = $item;
        }
        foreach ($out as &$list) usort($list, fn($a, $b) => (self::BAD[$b['level']] ?? 0) <=> (self::BAD[$a['level']] ?? 0));
        unset($list);

        $scored = fn(array $s) => array_keys(array_filter($s['modules'], fn($m) => $m['score'] !== null));
        $modules = [];
        foreach ($after['modules'] as $id => $m) {
            $modules[] = ['id' => $id, 'name' => $m['name'], 'before' => $before['modules'][$id]['score'] ?? null, 'after' => $m['score'], 'level' => $m['level']];
        }
        return [
            'scoreBefore' => $before['score'], 'scoreAfter' => $after['score'],
            'levelBefore' => $before['level'], 'levelAfter' => $after['level'],
            'issuesBefore' => $before['issues'], 'issuesAfter' => $after['issues'],
        ] + $out + [
            'modules' => $modules,
            'comparable' => ($before['app'] ?? '') === ($after['app'] ?? '') && $scored($before) == $scored($after),
        ];
    }
}
