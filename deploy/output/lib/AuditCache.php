<?php
/**
 * Resultados recientes que se sirven sin repetir el análisis.
 *
 * Cada persona recibe su propia fila en `audits` (mismo resultado, otro id y
 * sus propios datos). Compartir la fila hacía que el contacto del segundo
 * visitante machacara el del primero, y que el admin no se enterara de él.
 */
class AuditCache {

    /**
     * Análisis reciente de la URL que puede servir a quien la pide.
     *
     *   - Admin: cualquiera.
     *   - Usuario con cuenta: los suyos y los anónimos; nunca los de otra cuenta.
     *   - Visitante: solo los anónimos. Los de una cuenta borrada tampoco tienen
     *     dueño, pero siguen siendo privados (`was_private`).
     *
     * Solo análisis de verdad (`source_audit_id` NULL): si valieran las copias,
     * un resultado se renovaría a sí mismo y no caducaría nunca.
     */
    public static function find(Database $db, string $url, string $lang, int $ttl, bool $isAdmin, ?int $userId): ?array {
        $scope = '';
        $params = [$url, $lang, $db->nowMinus($ttl)];
        if (!$isAdmin && $userId !== null) {
            $scope = ' AND (user_id = ? OR (user_id IS NULL AND was_private = 0))';
            $params[] = $userId;
        } elseif (!$isAdmin) {
            $scope = ' AND user_id IS NULL AND was_private = 0';
        }
        // MySQL no distingue mayúsculas: /tienda no puede recibir el informe de /Tienda.
        $ids = $db->query(
            "SELECT id, url FROM audits
             WHERE url = ? AND lang = ? AND created_at > ?
               AND is_deleted = 0 AND source_audit_id IS NULL$scope
             ORDER BY created_at DESC LIMIT 20",
            $params
        );
        foreach ($ids as $row) {
            if ($row['url'] === $url) return $db->queryOne('SELECT * FROM audits WHERE id = ?', [$row['id']]);
        }
        return null;
    }

    /**
     * Fila que ya es de quien pide el informe, para no crearle otra cada vez.
     *
     *   - Admin sin datos de contacto: el propio análisis.
     *   - Usuario: la que está a su nombre.
     *   - Visitante: una de su misma IP que siga sin contacto, o que tenga el
     *     mismo email o WhatsApp que acaba de escribir.
     */
    public static function ownRow(Database $db, array $original, array $lead, bool $isAdmin, ?int $userId, string $ip): ?array {
        $hasLead = LeadCapture::hasData($lead);
        if ($isAdmin && !$hasLead) return $original;

        $candidates = [$original, ...$db->query(
            $userId !== null
                ? "SELECT id, user_id, project_id, ip_address, lead_name, lead_email, lead_whatsapp FROM audits
                   WHERE source_audit_id = ? AND is_deleted = 0 AND user_id = ? ORDER BY created_at DESC LIMIT 5"
                : "SELECT id, user_id, project_id, ip_address, lead_name, lead_email, lead_whatsapp FROM audits
                   WHERE source_audit_id = ? AND is_deleted = 0 AND user_id IS NULL AND ip_address = ? ORDER BY created_at DESC LIMIT 20",
            [$original['id'], $userId ?? $ip]
        )];

        foreach ($candidates as $row) {
            $owner = $row['user_id'] !== null ? (int) $row['user_id'] : null;
            if ($owner !== $userId) continue;
            if ($userId !== null) return $row;
            if ($ip === '' || $ip === 'unknown' || $row['ip_address'] !== $ip) continue;
            if (!LeadCapture::isCaptured($row) || self::sameContact($row, $lead)) return $row;
        }
        return null;
    }

    /**
     * Crea la fila de otra persona a partir de un análisis ya hecho.
     *
     * @param array $result Informe del original, ya decodificado.
     * @return string Id de la fila nueva.
     */
    public static function copy(Database $db, array $original, array $result, array $lead, ?int $userId, ?int $projectId, string $ip): string {
        $id = AuditOrchestrator::generateUuid();
        // El análisis interno se hizo para otra persona: no se copia.
        $result = PublicReport::strip($result);
        $result['id'] = $id;

        $db->execute(
            "INSERT INTO audits (
                id, url, domain, lead_name, lead_email, lead_whatsapp, lead_company,
                global_score, global_level, score_rev, is_wordpress, scan_duration_ms,
                result_json, waterfall_json, lang, user_id, project_id, source_audit_id, ip_address, created_at
             )
             SELECT ?, url, domain, ?, ?, ?, ?,
                    global_score, global_level, score_rev, is_wordpress, scan_duration_ms,
                    ?, waterfall_json, lang, ?, ?, id, ?, ?
             FROM audits WHERE id = ?",
            [
                $id,
                LeadCapture::orNull($lead['leadName'] ?? ''), LeadCapture::orNull($lead['leadEmail'] ?? ''),
                LeadCapture::orNull($lead['leadWhatsapp'] ?? ''), LeadCapture::orNull($lead['leadCompany'] ?? ''),
                JsonStore::encode($result),
                $userId, $projectId, $ip, date('Y-m-d H:i:s'),
                $original['id'],
            ]
        );
        return $id;
    }

    private static function sameContact(array $row, array $lead): bool {
        $email = strtolower(trim((string) ($lead['leadEmail'] ?? '')));
        if ($email !== '') return $email === strtolower(trim((string) $row['lead_email']));
        $phone = preg_replace('/\D+/', '', (string) ($lead['leadWhatsapp'] ?? ''));
        return $phone !== '' && $phone === preg_replace('/\D+/', '', (string) $row['lead_whatsapp']);
    }
}
