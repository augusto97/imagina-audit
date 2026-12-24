<?php
/**
 * Avisos cuando alguien deja sus datos:
 *   - correo al equipo,
 *   - webhook al CRM o automatización,
 *   - correo al prospecto con el enlace a su informe, en su idioma.
 *
 * Todo pasa por Outbox: si el envío falla, se reintenta.
 */
final class LeadNotifier {

    /** Correos automáticos a prospectos, entre todos. A mano no hay tope. */
    private const PROSPECT_EMAILS_PER_HOUR = 60;

    /**
     * @param string $origin public | user | admin. Si el análisis lo lanza el
     *   equipo (una llamada de venta), al prospecto no se le escribe solo:
     *   el admin decide desde el detalle del lead.
     */
    public static function captured(string $auditId, array $lead, string $origin = 'public'): void {
        try {
            $lead = LeadCapture::clean($lead);
            if ($lead['leadEmail'] === '' && $lead['leadWhatsapp'] === '') return;
            $report = ReportSummary::load($auditId);
            if (!$report) return;

            self::emailTeam($report, $lead);
            self::webhook('lead.created', $report, $lead);
            if ($origin === 'public' && ReportSummary::setting('prospect_email_enabled', true)) {
                self::emailProspect($report, $lead);
            }
            Outbox::flush(10);
        } catch (Throwable $e) {
            Logger::warning('LeadNotifier: ' . $e->getMessage());
        }
    }

    /** Envío a mano desde el detalle del lead. */
    public static function sendReport(string $auditId): array {
        $report = ReportSummary::load($auditId);
        if (!$report) return ['ok' => false, 'error' => Translator::t('admin_api.lead_detail.not_found')];
        if (ReportSummary::link('') === null) return ['ok' => false, 'error' => Translator::t('admin_api.outbox.no_app_url')];
        $id = self::emailProspect($report, $report['lead'], true);
        if ($id === null) return ['ok' => false, 'error' => Translator::t('admin_api.outbox.no_email')];
        return Outbox::sendNow($id);
    }

    /**
     * Prospectos cuyo análisis falló: el contacto solo está en la cola, así que
     * el equipo recibe un correo antes de que se limpie. Lo llama el cron.
     */
    public static function sweepFailed(): int {
        $n = 0;
        try {
            $db = Database::getInstance();
            $rows = $db->query(
                "SELECT audit_id, url, lead_data_json, error_message FROM audit_jobs WHERE status = 'failed' AND completed_at >= ? ORDER BY id LIMIT 100",
                [$db->nowMinus(3 * 86400)]
            );
            foreach ($rows as $row) {
                $reason = QueueManager::errorText($row['error_message']);
                $data = json_decode((string) $row['lead_data_json'], true) ?: [];
                $lead = LeadCapture::clean($data);
                if (!empty($data['failNotified']) || ($lead['leadEmail'] === '' && $lead['leadWhatsapp'] === '')) continue;
                $data['failNotified'] = true;
                $db->execute("UPDATE audit_jobs SET lead_data_json = ? WHERE audit_id = ?", [json_encode($data, JSON_UNESCAPED_UNICODE), $row['audit_id']]);
                self::toTeam('lead_failed', ['url' => $row['url'], 'reason' => $reason], $lead);
                self::webhook('lead.audit_failed', ['url' => $row['url'], 'domain' => Project::domainFromUrl($row['url']), 'error' => $reason], $lead);
                $n++;
            }
        } catch (Throwable $e) {
            Logger::warning('LeadNotifier::sweepFailed: ' . $e->getMessage());
        }
        return $n;
    }

    // ─── Correos ───────────────────────────────────────────────────

    private static function emailTeam(array $report, array $lead): void {
        self::toTeam('lead', [
            'domain' => $report['domain'],
            'url' => $report['url'],
            'score' => $report['score'],
            'link' => ReportSummary::link("admin/leads/{$report['id']}") ?? '',
        ], $lead, $report);
    }

    private static function toTeam(string $template, array $vars, array $lead, ?array $report = null): void {
        $to = (string) ReportSummary::setting('lead_notification_email', '');
        if ($to === '') return;
        ReportSummary::inLang(ReportSummary::adminLang(), function () use ($template, $vars, $lead, $to, $report) {
            $none = Translator::t('email.lead.fallback');
            $vars += [
                'level' => $report ? Translator::t("email.level.{$report['level']}") : '',
                'top' => $report ? self::bullets(ReportSummary::topNames($report)) : '',
                'name' => $lead['leadName'] ?: $none, 'email' => $lead['leadEmail'] ?: $none,
                'whatsapp' => $lead['leadWhatsapp'] ?: $none, 'company' => $lead['leadCompany'] ?: $none,
            ];
            Outbox::email($to, Translator::t("email.$template.subject", $vars), self::tidy(Translator::t("email.$template.body", $vars)), $report['id'] ?? null);
        });
    }

    private static function emailProspect(array $report, array $lead, bool $manual = false): ?int {
        $to = $lead['leadEmail'] ?? '';
        $link = ReportSummary::link("results/{$report['id']}");
        if (!LeadCapture::validEmail($to) || $link === null) return null;
        // El formulario es público: que no sirva para llenar el buzón de otro.
        if (!$manual && !RateLimiter::allow('prospect-email', 'mail:' . mb_strtolower($to), 3)) return null;
        // Ni para enviar correos en masa a nombre de la empresa.
        if (!$manual && !RateLimiter::allow('prospect-email-all', 'all', self::PROSPECT_EMAILS_PER_HOUR)) {
            Logger::warning('LeadNotifier: tope de correos a prospectos por hora alcanzado', ['audit_id' => $report['id']]);
            return null;
        }

        return ReportSummary::inLang($report['lang'], function () use ($report, $lead, $to, $link) {
            // El nombre lo escribe el visitante: solo se usa si parece un nombre.
            $name = trim((string) ($lead['leadName'] ?? ''));
            $name = preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'’-]{1,40}$/u', $name) ? $name : '';
            $whatsapp = preg_replace('/\D/', '', (string) ReportSummary::setting('company_whatsapp', ''));
            $vars = [
                'greeting' => $name === '' ? Translator::t('email.prospect.hello') : Translator::t('email.prospect.hello_name', ['name' => $name]),
                'domain' => $report['domain'],
                'score' => $report['score'],
                'level' => Translator::t("email.level.{$report['level']}"),
                'top' => $report['top'] ? Translator::t('email.prospect.top', ['list' => self::bullets(ReportSummary::topNames($report, 3))]) : '',
                'link' => $link,
                'note' => trim((string) ReportSummary::setting('prospect_email_note', '')),
                'whatsapp' => $whatsapp === '' ? '' : Translator::t('email.prospect.whatsapp', ['link' => "https://wa.me/$whatsapp"]),
                'company' => ReportSummary::companyName(),
            ];
            return Outbox::email($to, Translator::t('email.prospect.subject', $vars), self::tidy(Translator::t('email.prospect.body', $vars)), $report['id']);
        });
    }

    private static function bullets(array $items): string {
        return implode("\n", array_map(fn($i) => "• $i", $items));
    }

    /** Quita los huecos que dejan los apartados vacíos. */
    public static function tidy(string $body): string {
        return trim((string) preg_replace("/\n{3,}/", "\n\n", $body)) . "\n";
    }

    // ─── Webhook ───────────────────────────────────────────────────

    public static function webhookUrl(): string {
        return trim((string) ReportSummary::setting('lead_webhook_url', '')) ?: trim((string) env('LEAD_WEBHOOK_URL', ''));
    }

    private static function webhook(string $event, array $report, array $lead): void {
        $url = self::webhookUrl();
        if ($url === '') return;
        Outbox::webhook($url, $event, self::payload($report, $lead), $report['id'] ?? null);
    }

    public static function payload(array $report, array $lead): array {
        return [
            'lead' => [
                'name' => $lead['leadName'] ?: null, 'email' => $lead['leadEmail'] ?: null,
                'whatsapp' => $lead['leadWhatsapp'] ?: null, 'company' => $lead['leadCompany'] ?: null,
            ],
            'audit' => array_filter([
                'id' => $report['id'] ?? null,
                'url' => $report['url'],
                'domain' => $report['domain'],
                'score' => $report['score'] ?? null,
                'level' => $report['level'] ?? null,
                'criticalIssues' => $report['issues']['critical'] ?? null,
                'warningIssues' => $report['issues']['warning'] ?? null,
                'topIssues' => isset($report['top']) ? ReportSummary::inLang(ReportSummary::adminLang(), fn() => ReportSummary::topNames($report)) : null,
                'isWordPress' => $report['isWordPress'] ?? null,
                'language' => $report['lang'] ?? null,
                'reportUrl' => isset($report['id']) ? ReportSummary::link("results/{$report['id']}") : null,
                'adminUrl' => isset($report['id']) ? ReportSummary::link("admin/leads/{$report['id']}") : null,
                'error' => $report['error'] ?? null,
            ], fn($v) => $v !== null),
        ];
    }

    /** Envío de prueba con datos de ejemplo claramente marcados. */
    public static function testWebhook(string $url): array {
        $id = Outbox::webhook($url, 'test', self::payload(
            ['id' => null, 'url' => 'https://example.com', 'domain' => 'example.com', 'score' => 64, 'level' => 'warning', 'top' => [['module' => 'security', 'metric' => 'https_redirect', 'name' => 'Test']], 'lang' => Translator::getLang()],
            ['leadName' => 'Test', 'leadEmail' => 'test@example.com', 'leadWhatsapp' => '', 'leadCompany' => '']
        ) + ['test' => true]);
        $res = Outbox::sendNow($id);
        // Una prueba fallida no debe reintentarse sola.
        Database::getInstance()->execute("DELETE FROM outbox WHERE id = ?", [$id]);
        return $res;
    }
}
