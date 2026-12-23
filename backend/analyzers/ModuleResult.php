<?php
/**
 * Arma el resultado estándar de un módulo a partir de sus métricas.
 */

class ModuleResult {
    /**
     * @param array $metrics Métricas; los null (checks que no aplican) se descartan
     * @param string $summary Resumen propio; por defecto "<módulo>.summary"
     */
    public static function build(string $id, string $icon, array $metrics, string $summary = ''): array {
        $defaults = require dirname(__DIR__) . '/config/defaults.php';
        $metrics = array_values(array_filter($metrics));

        // Sin nada que puntuar el módulo no tiene nota: un 0 diría que todo está
        // mal cuando en realidad no se pudo comprobar nada.
        $score = Scoring::calculateModuleScore($metrics, [], $id);

        if ($summary === '') {
            $summary = $score === null
                ? Translator::t(!empty($defaults['scoring_base_metrics'][$id]) ? 'scoring.module.not_measured' : 'scoring.module.no_score')
                : Translator::t("$id.summary", ['score' => $score]);
        }
        $sales = (string) ($defaults["sales_$id"] ?? '');

        return [
            'id' => $id,
            'name' => Translator::t("modules.$id.name"),
            'icon' => $icon,
            'score' => $score,
            'level' => $score === null ? 'unknown' : Scoring::getLevel($score),
            'weight' => $defaults["weight_$id"] ?? 0.05,
            'metrics' => $metrics,
            'summary' => $summary,
            'salesMessage' => $sales !== '' ? $sales : Translator::t("modules.sales.$id"),
        ];
    }
}
