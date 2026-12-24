<?php
/**
 * Datos de contacto que deja un visitante y reglas del modo "gated".
 *
 * Un solo sitio para limpiar lo que llega del formulario, saber si un informe
 * ya tiene contacto y consultar qué exige el admin (/admin/settings).
 */
class LeadCapture {

    /** Tamaño de cada columna de `audits`. */
    private const MAX = ['leadName' => 255, 'leadEmail' => 255, 'leadWhatsapp' => 64, 'leadCompany' => 255];

    /** @return array{mode:string, requireEmail:bool, requireName:bool, requireWhatsapp:bool} */
    public static function config(): array {
        $cfg = array_intersect_key(
            require dirname(__DIR__) . '/config/defaults.php',
            array_flip(['lead_capture_mode', 'lead_gate_require_email', 'lead_gate_require_name', 'lead_gate_require_whatsapp'])
        );
        try {
            $rows = Database::getInstance()->query(
                "SELECT `key`, value FROM settings WHERE `key` IN ('lead_capture_mode','lead_gate_require_email','lead_gate_require_name','lead_gate_require_whatsapp')"
            );
            foreach ($rows as $r) $cfg[$r['key']] = $r['value'];
        } catch (Throwable $e) { /* valores de fábrica */ }

        $on = fn($v) => $v === true || $v === 1 || $v === '1' || $v === 'true';
        return [
            'mode' => $cfg['lead_capture_mode'] === 'gated' ? 'gated' : 'upfront',
            'requireEmail' => $on($cfg['lead_gate_require_email']),
            'requireName' => $on($cfg['lead_gate_require_name']),
            'requireWhatsapp' => $on($cfg['lead_gate_require_whatsapp']),
        ];
    }

    public static function isGated(): bool {
        return self::config()['mode'] === 'gated';
    }

    /**
     * Datos de contacto del cuerpo de la petición, sin caracteres de control
     * (saltos de línea incluidos) y recortados al tamaño de la columna.
     *
     * @return array{leadName:string, leadEmail:string, leadWhatsapp:string, leadCompany:string}
     */
    public static function clean(array $body): array {
        $out = [];
        foreach (self::MAX as $field => $max) {
            $value = $body[$field] ?? '';
            $value = is_scalar($value) ? (string) $value : '';
            $value = mb_scrub(mb_strcut($value, 0, $max * 8, 'UTF-8'), 'UTF-8');
            $value = trim(preg_replace('/[\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', $value) ?? '');
            // Un email recortado es otro email: se deja entero y no valida.
            $out[$field] = $field === 'leadEmail' ? $value : trim(mb_substr($value, 0, $max));
        }
        return $out;
    }

    public static function validEmail(string $email): bool {
        return strlen($email) <= self::MAX['leadEmail'] && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Qué le falta a un contacto para desbloquear un informe, según los campos
     * que exige el admin.
     *
     * @return ?string Clave del mensaje de error; null si está completo.
     */
    public static function missing(array $lead): ?string {
        $cfg = self::config();
        if ($cfg['requireEmail'] && $lead['leadEmail'] === '') return 'api.lead.email_required';
        if ($lead['leadEmail'] !== '' && !self::validEmail($lead['leadEmail'])) return 'api.lead.email_invalid';
        if ($cfg['requireName'] && $lead['leadName'] === '') return 'api.lead.name_required';
        if ($cfg['requireWhatsapp'] && $lead['leadWhatsapp'] === '') return 'api.lead.whatsapp_required';
        if ($lead['leadWhatsapp'] !== '' && !self::validPhone($lead['leadWhatsapp'])) return 'api.lead.whatsapp_invalid';
        // Sin campos obligatorios, un envío vacío no puede desbloquear nada: no
        // dejaría contacto y el informe seguiría cerrado.
        $row = ['lead_name' => $lead['leadName'], 'lead_email' => $lead['leadEmail'], 'lead_whatsapp' => $lead['leadWhatsapp']];
        return self::isCaptured($row) ? null : 'api.lead.contact_required';
    }

    /** Un teléfono con prefijo o sin él tiene al menos 7 cifras. */
    public static function validPhone(string $phone): bool {
        return strlen(preg_replace('/\D+/', '', $phone) ?? '') >= 7;
    }

    /** ¿Trae algún dato con el que se pueda identificar a la persona? */
    public static function hasData(array $lead): bool {
        return trim(implode('', array_intersect_key($lead, self::MAX))) !== '';
    }

    /**
     * ¿El informe ya tiene contacto? Hace falta email o WhatsApp; el nombre
     * solo basta si el admin no exige ninguno de los dos.
     *
     * @param array $row Fila de `audits` con lead_name, lead_email y lead_whatsapp.
     */
    public static function isCaptured(array $row): bool {
        if (trim((string) ($row['lead_email'] ?? '')) !== '') return true;
        if (trim((string) ($row['lead_whatsapp'] ?? '')) !== '') return true;
        if (trim((string) ($row['lead_name'] ?? '')) === '') return false;
        $cfg = self::config();
        return !$cfg['requireEmail'] && !$cfg['requireWhatsapp'];
    }

    /**
     * Guarda el contacto solo si el informe todavía no tiene ninguno. La
     * condición va dentro del UPDATE: con dos envíos a la vez gana el primero.
     *
     * @return bool true si se guardó, false si ya había un contacto.
     */
    public static function store(Database $db, string $auditId, array $lead): bool {
        $cfg = self::config();
        $nameIsEnough = !$cfg['requireEmail'] && !$cfg['requireWhatsapp'];
        return $db->execute(
            "UPDATE audits SET lead_name = COALESCE(?, lead_name), lead_email = ?, lead_whatsapp = ?, lead_company = COALESCE(?, lead_company)
             WHERE id = ? AND is_deleted = 0
               AND COALESCE(lead_email, '') = '' AND COALESCE(lead_whatsapp, '') = ''"
               . ($nameIsEnough ? " AND COALESCE(lead_name, '') = ''" : ''),
            [
                self::orNull($lead['leadName'] ?? ''), self::orNull($lead['leadEmail'] ?? ''),
                self::orNull($lead['leadWhatsapp'] ?? ''), self::orNull($lead['leadCompany'] ?? ''),
                $auditId,
            ]
        ) > 0;
    }

    public static function orNull(?string $v): ?string {
        return $v === null || trim($v) === '' ? null : $v;
    }
}
