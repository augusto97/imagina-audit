<?php
/**
 * Datos personales de los informes: borrarlos del todo y no guardarlos más
 * tiempo del necesario.
 */
final class AuditData {

    /** Tablas que guardan algo de un informe por `audit_id`. */
    private const CHILDREN = ['audit_jobs', 'wp_snapshots', 'checklist_items', 'outbox', 'proposals'];

    /** Días que se conserva la IP de quien pidió un análisis. */
    public const IP_DAYS = 30;

    /**
     * Borra informes con todo lo que cuelga de ellos. `audit_jobs` guarda otra
     * copia del contacto: sin borrarla, el lead seguía en la base.
     *
     * @param string[] $ids
     * @return int Informes borrados.
     */
    public static function delete(Database $db, array $ids): int {
        $ids = array_values(array_unique(array_filter($ids, 'is_string')));
        if (!$ids) return 0;
        return $db->transaction(function (Database $db) use ($ids) {
            $deleted = 0;
            foreach (array_chunk($ids, 200) as $chunk) {
                $in = implode(',', array_fill(0, count($chunk), '?'));
                $deleted += $db->execute("DELETE FROM audits WHERE id IN ($in)", $chunk);
                foreach (self::CHILDREN as $table) {
                    $db->execute("DELETE FROM $table WHERE audit_id IN ($in)", $chunk);
                }
            }
            return $deleted;
        });
    }

    /**
     * Restos de informes que ya no existen (borrados por retención o por
     * versiones anteriores). Los trabajos pendientes o fallidos se respetan:
     * nunca llegaron a tener informe.
     */
    public static function sweepOrphans(Database $db): int {
        $gone = 'NOT EXISTS (SELECT 1 FROM audits WHERE audits.id = %s.audit_id)';
        $n = $db->execute("DELETE FROM audit_jobs WHERE status = 'completed' AND completed_at < ? AND " . sprintf($gone, 'audit_jobs'), [$db->nowMinus(300)]);
        foreach (['wp_snapshots', 'checklist_items'] as $table) {
            $n += $db->execute("DELETE FROM $table WHERE " . sprintf($gone, $table));
        }
        return $n;
    }

    /** Olvida las IP antiguas. Las recientes hacen falta para los límites y la caché. */
    public static function forgetIps(Database $db, int $days = self::IP_DAYS): int {
        $limit = $db->nowMinus($days * 86400);
        $n = 0;
        foreach (['audits', 'audit_jobs'] as $table) {
            $n += $db->execute("UPDATE $table SET ip_address = NULL WHERE ip_address IS NOT NULL AND created_at < ?", [$limit]);
        }
        return $n;
    }
}
