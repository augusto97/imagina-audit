<?php
/**
 * Pone al día las notas guardadas en `audits` (global_score, global_level).
 *
 * El informe se calcula al leer con la configuración actual; los listados, el
 * panel y las exportaciones leen las columnas. Sin esto, cambiar un ajuste de
 * puntuación dejaba dos notas distintas para el mismo informe.
 *
 * Trabaja por tandas con límite de tiempo: la llaman el cron, el panel y la
 * pantalla de Puntuación hasta que no queda nada pendiente.
 */
class ScoreSync {

    /** Informes cuya nota se calculó con otra fórmula o configuración. */
    public static function pending(Database $db): int {
        return (int) $db->scalar(
            "SELECT COUNT(*) FROM audits WHERE score_rev IS NULL OR score_rev <> ?",
            [Scoring::revision()]
        );
    }

    /**
     * Recalcula hasta que se acabe el tiempo o el trabajo.
     * @return array{updated:int, pending:int}
     */
    public static function run(Database $db, int $maxMs = 1500, int $batch = 25): array {
        $rev = Scoring::revision();
        $start = microtime(true);
        $updated = 0;

        do {
            $rows = $db->query(
                "SELECT id, result_json FROM audits WHERE score_rev IS NULL OR score_rev <> ? ORDER BY created_at DESC LIMIT " . max(1, $batch),
                [$rev]
            );
            foreach ($rows as $row) {
                $audit = JsonStore::decode($row['result_json']);
                if (is_array($audit) && !empty($audit['modules'])) {
                    $audit = Scoring::finalize($audit);
                    $db->execute(
                        "UPDATE audits SET global_score = ?, global_level = ?, score_rev = ? WHERE id = ?",
                        [$audit['globalScore'], $audit['globalLevel'], $rev, $row['id']]
                    );
                } else {
                    // Informe ilegible: se marca para no reintentarlo eternamente.
                    $db->execute("UPDATE audits SET score_rev = ? WHERE id = ?", [$rev, $row['id']]);
                }
                $updated++;
                if ((microtime(true) - $start) * 1000 > $maxMs) break 2;
            }
        } while ($rows);

        return ['updated' => $updated, 'pending' => self::pending($db)];
    }

    /** Variante que nunca rompe la petición que la llama. */
    public static function tick(int $maxMs = 1500): void {
        try {
            self::run(Database::getInstance(), $maxMs);
        } catch (Throwable $e) {
            if (class_exists('Logger')) Logger::warning('ScoreSync falló: ' . $e->getMessage());
        }
    }
}
