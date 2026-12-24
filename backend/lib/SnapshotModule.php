<?php
/**
 * Análisis interno (plugin wp-snapshot) dentro de un informe ya hecho.
 *
 * Es un módulo más y no depende de los otros: se cambia ese y se recalcula la
 * nota. Antes se repetía el análisis entero, que tardaba casi un minuto,
 * gastaba consultas de PageSpeed y no contaba en la cuota del cliente.
 */
class SnapshotModule {

    private const ID = 'wp_internal';

    /**
     * Pone (o quita, con null) el análisis interno de un informe.
     *
     * @param ?array $snapshot Datos del plugin, ya validados.
     * @return ?array Informe tal como quedó guardado; null si no se pudo leer.
     */
    public static function apply(Database $db, string $auditId, ?array $snapshot): ?array {
        $report = $db->transaction(function () use ($db, $auditId, $snapshot) {
            $row = $db->queryOne('SELECT lang, result_json FROM audits WHERE id = ?', [$auditId]);
            $report = $row ? JsonStore::decode($row['result_json']) : null;
            if (!is_array($report) || !is_array($report['modules'] ?? null)) return null;

            $modules = array_values(array_filter($report['modules'], fn($m) => ($m['id'] ?? '') !== self::ID));
            // El informe sigue en el idioma en que se pidió, no en el del panel.
            $report = ReportSummary::inLang(
                ReportSummary::langOf($report, $row['lang']),
                function () use ($report, $modules, $snapshot) {
                    if ($snapshot !== null) $modules[] = (new WpSnapshotAnalyzer($snapshot))->analyze();
                    $report['modules'] = $modules;
                    return Scoring::finalize($report);
                }
            );
            $db->execute(
                'UPDATE audits SET global_score = ?, global_level = ?, score_rev = ?, result_json = ? WHERE id = ?',
                [$report['globalScore'], $report['globalLevel'], Scoring::revision(), JsonStore::encode($report), $auditId]
            );
            return $report;
        });
        if ($report === null) return null;

        // Si es de un proyecto, su lista de tareas incluye lo que solo se ve por dentro.
        $projectId = $db->scalar('SELECT project_id FROM audits WHERE id = ?', [$auditId]);
        if ($projectId !== null && $projectId !== false) {
            try {
                Project::reconcileChecklist($db, (int) $projectId, Project::flattenMetrics($report));
            } catch (Throwable $e) {
                Logger::warning('reconcileChecklist post-snapshot falló: ' . $e->getMessage());
            }
        }
        return $report;
    }
}
