<?php
/**
 * Un informe en pocas líneas: lo que necesitan los correos, los webhooks, la
 * vista previa al compartir y la vigilancia.
 */
final class ReportSummary {

    /** @return array|null Resumen con la nota según la configuración actual. */
    public static function load(string $auditId): ?array {
        $row = Database::getInstance()->queryOne(
            "SELECT id, url, domain, result_json, lang, is_wordpress, created_at, lead_name, lead_email, lead_whatsapp, lead_company
             FROM audits WHERE id = ? AND is_deleted = 0",
            [$auditId]
        );
        $result = $row ? JsonStore::decode($row['result_json']) : null;
        if (!is_array($result)) return null;
        // Nada del análisis interno sale de aquí.
        $result = Scoring::finalize(PublicReport::strip($result));
        return [
            'id' => $row['id'],
            'url' => $row['url'],
            'domain' => $row['domain'],
            'lang' => $row['lang'] ?: Translator::DEFAULT_LANG,
            'isWordPress' => (int) $row['is_wordpress'] === 1,
            'createdAt' => $row['created_at'],
            'score' => (int) $result['globalScore'],
            'level' => (string) $result['globalLevel'],
            'issues' => $result['totalIssues'],
            'top' => array_values(array_filter(array_map(
                fn($s) => (string) ($s['name'] ?? $s['problem'] ?? ''),
                array_slice($result['solutionMap'] ?? [], 0, 5)
            ))),
            'lead' => [
                'leadName' => (string) $row['lead_name'], 'leadEmail' => (string) $row['lead_email'],
                'leadWhatsapp' => (string) $row['lead_whatsapp'], 'leadCompany' => (string) $row['lead_company'],
            ],
            'result' => $result,
        ];
    }

    /**
     * Dirección absoluta de una página de la app, para correos y webhooks.
     * Solo con `app_url`: la cabecera Host la elige quien hace la petición.
     */
    public static function link(string $path): ?string {
        $base = QueueManager::configuredBaseUrl();
        return $base === null ? null : rtrim($base, '/') . '/' . ltrim($path, '/');
    }

    /**
     * La primera vez que el admin abre el panel se guardan la dirección pública
     * y su idioma. Sin dirección no se pueden mandar enlaces por correo.
     */
    public static function rememberContext(): void {
        try {
            $db = Database::getInstance();
            if (QueueManager::configuredBaseUrl() === null) $db->setting('app_url', QueueManager::appBaseUrl());
            $lang = Translator::getLang();
            if ($db->scalar("SELECT value FROM settings WHERE `key` = 'admin_lang'") !== $lang) $db->setting('admin_lang', $lang);
        } catch (Throwable $e) {
            Logger::warning('rememberContext: ' . $e->getMessage());
        }
    }

    public static function adminLang(): string {
        $lang = (string) Database::getInstance()->scalar("SELECT value FROM settings WHERE `key` = 'admin_lang'");
        return in_array($lang, Translator::supported(), true) ? $lang : 'es';
    }

    /** Ejecuta algo en otro idioma y vuelve al anterior. */
    public static function inLang(string $lang, callable $fn): mixed {
        $before = Translator::getLang();
        Translator::setLang($lang);
        try {
            return $fn();
        } finally {
            Translator::setLang($before);
        }
    }

    public static function setting(string $key, mixed $default = ''): mixed {
        $v = Database::getInstance()->scalar("SELECT value FROM settings WHERE `key` = ?", [$key]);
        if ($v === null || $v === false) return $default;
        return is_bool($default) ? $v === '1' : $v;
    }

    public static function companyName(): string {
        return (string) self::setting('company_name', '') ?: 'Imagina Audit';
    }
}
