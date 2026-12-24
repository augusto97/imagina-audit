<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;

/**
 * Avisos, vigilancia, sitio completo y propuestas. Los mismos casos corren en
 * SQLite y en MySQL/MariaDB: cada clase que use el trait prepara $this->db y
 * llama a prepare() y cleanUp().
 */
trait FeatureCases
{
    private Database $db;
    /** @var array<int, array> Lo que salió: filas de la bandeja con su contenido. */
    private array $sent = [];
    private ?string $sendError = null;
    /** @var array<string, array{0:int, 1:string, 2?:array}> url → código, contenido, cabeceras */
    private array $web = [];

    private function prepare(): void
    {
        Scoring::resetConfig();
        Translator::reset();
        PublicTexts::reset();
        Translator::setLang('es');
        $this->sent = [];
        Outbox::setTransport(function (array $row): ?string {
            if ($this->sendError !== null) return $this->sendError;
            $this->sent[] = $row;
            return null;
        });
        Fetcher::setTransport(function (string $method, string $url): array {
            [$code, $body, $headers] = ($this->web[$url] ?? [404, 'no existe']) + [2 => []];
            return ['statusCode' => $code, 'body' => $body, 'headers' => $headers + ['content-type' => 'text/html; charset=utf-8']];
        });
        $this->db->setting('app_url', 'https://audit.ejemplo.test');
        $this->db->setting('admin_lang', 'es');
        $this->db->setting('lead_notification_email', 'equipo@ejemplo.test');
        $this->db->setting('company_name', 'Agencia Prueba');
    }

    private function cleanUp(): void
    {
        Outbox::setTransport(null);
        Fetcher::setTransport(null);
        Fetcher::endScan();
        Scoring::resetConfig();
        Translator::reset();
        PublicTexts::reset();
    }

    /** @param array<string, array<string, ?int>> $scores área → comprobación → nota */
    private function fakeResult(string $id, array $scores, string $lang = 'es'): array
    {
        return ReportSummary::inLang($lang, function () use ($id, $scores) {
            $modules = [];
            foreach ($scores as $module => $metrics) {
                $list = [];
                foreach ($metrics as $metric => $score) {
                    $name = MetricCatalog::name($module, $metric) ?? $metric;
                    $list[] = Scoring::createMetric($metric, $name, $score, "valor $score", $score, "Descripción de $metric", 'Recomendación', "Solución de $metric");
                }
                $modules[] = ['id' => $module, 'name' => Translator::t("modules.$module.name"), 'icon' => 'x', 'score' => 0, 'level' => 'good', 'weight' => 0.2, 'metrics' => $list, 'summary' => '', 'salesMessage' => ''];
            }
            return ['id' => $id, 'url' => 'https://cliente.test', 'domain' => 'cliente.test', 'timestamp' => date('c'), 'scanDurationMs' => 900,
                'globalScore' => 0, 'globalLevel' => 'good', 'totalIssues' => [], 'isWordPress' => true, 'modules' => $modules, 'solutionMap' => []];
        });
    }

    private function saveAudit(array $scores, string $lang = 'es', array $lead = [], ?string $id = null): string
    {
        $id ??= AuditOrchestrator::generateUuid();
        $this->db->execute(
            'INSERT INTO audits (id, url, domain, lead_name, lead_email, lead_whatsapp, lead_company, global_score, global_level, is_wordpress, scan_duration_ms, result_json, lang, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 50, ?, 1, 900, ?, ?, ?)',
            [$id, 'https://cliente.test', 'cliente.test', $lead['leadName'] ?? null, $lead['leadEmail'] ?? null, $lead['leadWhatsapp'] ?? null, $lead['leadCompany'] ?? null,
                'warning', JsonStore::encode($this->fakeResult($id, $scores, $lang)), $lang, date('Y-m-d H:i:s')]
        );
        return $id;
    }

    private function sentTo(string $target): array
    {
        return array_values(array_filter($this->sent, fn($r) => $r['target'] === $target));
    }

    // ─── Bandeja de salida ──────────────────────────────────────────────

    #[Test]
    public function a_failed_send_is_retried_later_and_finally_given_up(): void
    {
        $this->sendError = 'HTTP 500';
        $id = Outbox::webhook('https://crm.test/hook', 'test', ['a' => 1]);
        for ($i = 1; $i <= 6; $i++) {
            $this->assertSame(['sent' => 0, 'failed' => 1], Outbox::flush(), "intento $i");
            $this->assertSame(['sent' => 0, 'failed' => 0], Outbox::flush(), 'no se repite hasta que toca');
            $problem = Outbox::problems()[0];
            $this->assertSame([$id, $i, 'HTTP 500'], [$problem['id'], $problem['attempts'], $problem['error']]);
            $this->db->execute('UPDATE outbox SET next_attempt_at = ?', [date('Y-m-d H:i:s', time() - 1)]);
        }
        $this->assertSame('failed', Outbox::problems()[0]['status']);
        $this->assertSame(['sent' => 0, 'failed' => 0], Outbox::flush(), 'dado por fallido');

        // El admin puede reintentarlo a mano cuando lo arregla.
        $this->sendError = null;
        $this->assertSame(['ok' => true, 'error' => null], Outbox::sendNow($id));
        $this->assertSame([], Outbox::problems());
        $this->assertFalse(Outbox::sendNow($id)['ok'], 'no se envía dos veces');
        $this->assertSame('', $this->db->scalar('SELECT payload FROM outbox WHERE id = ?', [$id]), 'no guarda datos de contacto de más');
    }

    #[Test]
    public function a_send_interrupted_halfway_is_recovered(): void
    {
        $id = Outbox::email('a@b.test', 'Asunto', 'Texto');
        $this->db->execute("UPDATE outbox SET status = 'sending', next_attempt_at = ? WHERE id = ?", [date('Y-m-d H:i:s', time() - 600), $id]);
        $this->assertSame(1, Outbox::flush()['sent']);
        $this->assertNull(Outbox::email('no es un correo', 'x', 'y'));
    }

    #[Test]
    public function old_sends_are_cleaned_up(): void
    {
        Outbox::email('a@b.test', 'Viejo', 'x');
        Outbox::email('a@b.test', 'Nuevo', 'x');
        Outbox::flush();
        $this->db->execute("UPDATE outbox SET created_at = ? WHERE subject = 'Viejo'", [date('Y-m-d H:i:s', time() - 8 * 86400)]);
        $this->assertSame(1, Outbox::prune());
        $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM outbox'));
    }

    // ─── Avisos de leads ────────────────────────────────────────────────

    #[Test]
    public function a_new_contact_notifies_team_crm_and_prospect_each_in_their_language(): void
    {
        $this->db->setting('lead_webhook_url', 'https://crm.test/hook');
        $lead = ['leadName' => 'Ana', 'leadEmail' => 'ana@cliente.test', 'leadWhatsapp' => '+573001112233', 'leadCompany' => 'Cliente SAS'];
        $id = $this->saveAudit(['security' => ['https_redirect' => 0, 'spf' => 100]], 'en', $lead);
        LeadNotifier::captured($id, $lead);

        $team = $this->sentTo('equipo@ejemplo.test')[0];
        $this->assertStringContainsString('cliente.test', $team['subject']);
        $this->assertStringContainsString((string) ReportSummary::inLang('es', fn() => MetricCatalog::name('security', 'https_redirect')), $team['payload']);
        $this->assertStringContainsString("https://audit.ejemplo.test/admin/leads/$id", $team['payload']);
        $this->assertStringContainsString('+573001112233', $team['payload']);

        $prospect = $this->sentTo('ana@cliente.test')[0];
        $this->assertStringContainsString("https://audit.ejemplo.test/results/$id", $prospect['payload']);
        $this->assertStringContainsString((string) ReportSummary::inLang('en', fn() => MetricCatalog::name('security', 'https_redirect')), $prospect['payload']);
        $this->assertStringContainsString('Agencia Prueba', $prospect['payload']);
        $this->assertStringNotContainsString('/admin/', $prospect['payload']);

        $hook = json_decode($this->sentTo('https://crm.test/hook')[0]['payload'], true);
        $this->assertSame('lead.created', $hook['event']);
        $this->assertSame('ana@cliente.test', $hook['lead']['email']);
        $this->assertSame(['id' => $id, 'domain' => 'cliente.test', 'language' => 'en'], array_intersect_key($hook['audit'], ['id' => 1, 'domain' => 1, 'language' => 1]));
        foreach ([$team, $prospect] as $mail) $this->assertDoesNotMatchRegularExpression('/\{\{|email\.\w+\./', $mail['subject'] . $mail['payload'], 'sin textos por traducir');
    }

    #[Test]
    public function the_prospect_is_not_written_to_when_the_team_ran_the_scan_or_turned_it_off(): void
    {
        $lead = ['leadName' => 'Ana', 'leadEmail' => 'ana@cliente.test', 'leadWhatsapp' => '', 'leadCompany' => ''];
        $id = $this->saveAudit(['security' => ['spf' => 0]], 'es', $lead);
        LeadNotifier::captured($id, $lead, 'admin');
        $this->assertCount(0, $this->sentTo('ana@cliente.test'));
        $this->assertCount(1, $this->sentTo('equipo@ejemplo.test'));

        $this->assertTrue(LeadNotifier::sendReport($id)['ok'], 'el admin lo manda cuando quiere');
        $this->assertCount(1, $this->sentTo('ana@cliente.test'));

        $this->db->setting('prospect_email_enabled', '0');
        LeadNotifier::captured($id, $lead);
        $this->assertCount(1, $this->sentTo('ana@cliente.test'));
    }

    #[Test]
    public function the_form_cannot_flood_someone_elses_inbox_or_send_their_text(): void
    {
        $lead = ['leadName' => 'Gana dinero en http://malo.test', 'leadEmail' => 'victima@otro.test', 'leadWhatsapp' => '', 'leadCompany' => ''];
        for ($i = 0; $i < 6; $i++) LeadNotifier::captured($this->saveAudit(['security' => ['spf' => 0]], 'es', $lead), $lead);
        $mails = $this->sentTo('victima@otro.test');
        $this->assertCount(3, $mails);
        $this->assertStringNotContainsString('malo.test', $mails[0]['subject'] . $mails[0]['payload']);
    }

    #[Test]
    public function a_contact_whose_scan_failed_is_reported_once(): void
    {
        $this->db->setting('lead_webhook_url', 'https://crm.test/hook');
        $now = date('Y-m-d H:i:s');
        $this->db->execute(
            "INSERT INTO audit_jobs (audit_id, url, lead_data_json, status, attempts, error_message, created_at, completed_at) VALUES (?, ?, ?, 'failed', 1, ?, ?, ?)",
            [AuditOrchestrator::generateUuid(), 'https://caido.test', json_encode(['leadEmail' => 'ana@cliente.test', 'leadName' => 'Ana']), 'No respondió', $now, $now]
        );
        $this->assertSame(1, LeadNotifier::sweepFailed());
        $this->assertSame(0, LeadNotifier::sweepFailed());
        Outbox::flush();
        $this->assertStringContainsString('ana@cliente.test', $this->sentTo('equipo@ejemplo.test')[0]['payload']);
        $this->assertSame('lead.audit_failed', json_decode($this->sentTo('https://crm.test/hook')[0]['payload'], true)['event']);
    }

    #[Test]
    public function without_a_public_address_there_are_no_broken_links(): void
    {
        $this->db->execute("DELETE FROM settings WHERE `key` = 'app_url'");
        $lead = ['leadName' => 'Ana', 'leadEmail' => 'ana@cliente.test', 'leadWhatsapp' => '', 'leadCompany' => ''];
        $id = $this->saveAudit(['security' => ['spf' => 0]], 'es', $lead);
        LeadNotifier::captured($id, $lead);
        $this->assertCount(0, $this->sentTo('ana@cliente.test'));
        $this->assertStringNotContainsString('http:///', $this->sentTo('equipo@ejemplo.test')[0]['payload']);
        $this->assertFalse(LeadNotifier::sendReport($id)['ok']);
    }

    // ─── Resumen e idioma ───────────────────────────────────────────────

    #[Test]
    public function the_language_of_old_reports_is_recognised(): void
    {
        $scores = ['security' => ['spf' => 0], 'mobile' => ['viewport' => 100]];
        $this->assertSame('es', ReportSummary::langOf($this->fakeResult('x', $scores, 'es'), 'en'), 'la columna decía siempre en');
        $this->assertSame('en', ReportSummary::langOf($this->fakeResult('x', $scores, 'en'), 'en'));
        $this->assertSame('es', ReportSummary::langOf(['modules' => []], 'es'));
    }

    // ─── Antes y después ────────────────────────────────────────────────

    #[Test]
    public function the_comparison_only_counts_what_was_measured_both_times(): void
    {
        $snap = fn(array $scores) => AuditDiff::snapshot(Scoring::finalize($this->fakeResult('x', $scores)));
        $c = AuditDiff::between(
            $snap(['security' => ['https_redirect' => 0, 'spf' => 100, 'dmarc' => 0, 'ssl_valid' => 60]]),
            $snap(['security' => ['https_redirect' => 100, 'spf' => 0, 'dmarc' => 60, 'ssl_valid' => 0, 'weak_tls' => 0], 'performance' => ['pagespeed_mobile' => 10]])
        );
        $ids = fn(string $k) => array_column($c[$k], 'id');
        $this->assertSame(['https_redirect'], $ids('resolved'));
        $this->assertSame(['spf'], $ids('appeared'));
        $this->assertSame(['ssl_valid'], $ids('worsened'));
        $this->assertSame(['dmarc'], $ids('improved'));
        $this->assertEqualsCanonicalizing(['weak_tls', 'pagespeed_mobile'], $ids('pending'), 'antes no se midió: no es nuevo');
        $this->assertFalse($c['comparable'], 'la nota ahora cuenta un área más');

        $only = fn(int $score, bool $comparable) => ['appeared' => [], 'worsened' => [], 'comparable' => $comparable, 'scoreBefore' => 80, 'scoreAfter' => $score];
        $this->assertTrue(Monitor::isAlert($only(75, true), 5));
        $this->assertFalse(Monitor::isAlert($only(76, true), 5));
        $this->assertFalse(Monitor::isAlert($only(40, false), 5));
        $this->assertTrue(Monitor::isAlert($c, 50), 'un problema crítico nuevo avisa siempre');
        $this->assertFalse(Monitor::isAlert(['appeared' => [['level' => 'warning']]] + $only(78, true), 5), 'una advertencia suelta no');
    }

    // ─── Vigilancia ─────────────────────────────────────────────────────

    private function monitor(array $in = []): array
    {
        return (new Monitor($this->db))->save($in + ['name' => 'Cliente', 'url' => 'https://cliente.test', 'lang' => 'es', 'emails' => ['cliente@cliente.test', 'mal'], 'frequency' => 'weekly', 'notify' => 'changes']);
    }

    /** Una revisión completa: vence, se encola, "se analiza" y se recoge. */
    private function runMonitor(int $id, array $scores): void
    {
        $this->db->execute('UPDATE monitors SET next_run_at = ? WHERE id = ?', [date('Y-m-d H:i:s', time() - 60), $id]);
        $mon = new Monitor($this->db);
        $this->assertSame(1, $mon->enqueueDue());
        $this->assertSame(0, $mon->enqueueDue(), 'dos cron a la vez no repiten');
        $auditId = $this->db->scalar("SELECT audit_id FROM monitor_runs WHERE monitor_id = ? AND status = 'queued'", [$id]);
        $job = $this->db->queryOne('SELECT * FROM audit_jobs WHERE audit_id = ?', [$auditId]);
        $this->assertSame('queued', $job['status']);
        $this->saveAudit($scores, 'es', [], $auditId);
        $this->db->execute("UPDATE audit_jobs SET status = 'completed' WHERE audit_id = ?", [$auditId]);
        $this->assertSame(1, $mon->collect());
        $this->assertSame(0, $mon->collect());
        Outbox::flush();
    }

    #[Test]
    public function monitoring_warns_only_when_something_gets_worse(): void
    {
        $this->db->setting('lead_webhook_url', 'https://crm.test/hook');
        $m = $this->monitor();
        $this->assertSame(['cliente@cliente.test'], $m['emails']);
        $good = ['security' => ['https_redirect' => 100, 'spf' => 0, 'dmarc' => 100]];

        $this->runMonitor($m['id'], $good);
        $this->runMonitor($m['id'], $good);
        $this->assertSame([], $this->sent, 'sin novedades no se molesta a nadie');

        $this->runMonitor($m['id'], ['security' => ['https_redirect' => 0, 'spf' => 100, 'dmarc' => 100]]);
        $mail = $this->sentTo('cliente@cliente.test');
        $this->assertCount(1, $mail);
        $this->assertStringContainsString((string) MetricCatalog::name('security', 'https_redirect'), $mail[0]['payload']);
        $this->assertDoesNotMatchRegularExpression('/\{\{|email\.\w+\./', $mail[0]['subject'] . $mail[0]['payload']);
        $hook = json_decode($this->sentTo('https://crm.test/hook')[0]['payload'], true);
        $this->assertSame(['monitor.alert', [MetricCatalog::name('security', 'https_redirect')]], [$hook['event'], $hook['newProblems']]);

        $detail = (new Monitor($this->db))->get($m['id']);
        $this->assertCount(3, $detail['runs']);
        $this->assertSame(['https_redirect'], array_column($detail['progress']['appeared'], 'id'));
        $this->assertSame(['spf'], array_column($detail['progress']['resolved'], 'id'));
        $this->assertGreaterThan(date('Y-m-d H:i:s', time() + 6 * 86400), $detail['nextRunAt']);
    }

    #[Test]
    public function monitoring_can_report_every_time_and_reports_failures(): void
    {
        $m = $this->monitor(['notify' => 'always', 'emails' => []]);
        $this->runMonitor($m['id'], ['security' => ['spf' => 100]]);
        $this->assertCount(1, $this->sent);
        $this->assertCount(1, $this->sentTo('equipo@ejemplo.test'), 'sin correos propios va al del equipo');

        $this->db->execute('UPDATE monitors SET next_run_at = ?', [date('Y-m-d H:i:s', time() - 60)]);
        $mon = new Monitor($this->db);
        $mon->enqueueDue();
        $this->db->execute("UPDATE audit_jobs SET status = 'failed', error_message = 'El sitio no responde' WHERE status = 'queued'");
        $this->assertSame(1, $mon->collect());
        Outbox::flush();
        $this->assertStringContainsString('El sitio no responde', $this->sent[1]['payload']);
        $this->assertSame('failed', $mon->get($m['id'])['lastRun']['status']);
    }

    #[Test]
    public function changing_the_monitored_address_starts_over(): void
    {
        $m = $this->monitor();
        $this->runMonitor($m['id'], ['security' => ['spf' => 100]]);
        $same = (new Monitor($this->db))->save(['name' => 'Otro nombre', 'url' => 'https://cliente.test'], $m['id']);
        $this->assertCount(1, $same['runs']);
        $other = (new Monitor($this->db))->save(['url' => 'https://nuevo.test'], $m['id']);
        $this->assertSame([], $other['runs']);
        $this->assertSame('nuevo.test', $other['domain']);
    }

    #[Test]
    public function the_shared_progress_has_no_internal_data_and_can_be_withdrawn(): void
    {
        $mon = new Monitor($this->db);
        $m = $this->monitor();
        $this->runMonitor($m['id'], ['security' => ['spf' => 0]]);
        $token = $mon->share($m['id'], true)['shareToken'];
        $this->assertSame($token, $mon->share($m['id'], true)['shareToken'], 'el enlace no cambia');
        $json = json_encode($mon->getShared($token));
        foreach (['cliente@cliente.test', 'auditId', 'shareToken', 'emails'] as $private) $this->assertStringNotContainsString($private, $json);
        $mon->share($m['id'], false);
        $this->assertNull($mon->getShared($token));
        $this->assertNull($mon->getShared("' OR 1=1 --"));

        $audits = (int) $this->db->scalar('SELECT COUNT(*) FROM audits');
        $mon->delete($m['id']);
        $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM monitor_runs'));
        $this->assertSame($audits, (int) $this->db->scalar('SELECT COUNT(*) FROM audits'), 'los informes se conservan');
    }

    #[Test]
    public function monitoring_keeps_summaries_but_not_every_full_report(): void
    {
        $m = $this->monitor();
        for ($i = 0; $i < 14; $i++) $this->runMonitor($m['id'], ['security' => ['spf' => 100]]);
        $detail = (new Monitor($this->db))->get($m['id']);
        $this->assertCount(14, $detail['runs']);
        $this->assertSame(12, (int) $this->db->scalar('SELECT COUNT(*) FROM audits'));
        $this->assertNull(end($detail['runs'])['auditId'], 'la más antigua ya no enlaza a un informe que no está');
    }

    // ─── Sitio completo ─────────────────────────────────────────────────

    private function page(string $title, string $body = '', string $head = ''): array
    {
        $text = str_repeat('palabra útil del contenido ', 60);
        return [200, "<!DOCTYPE html><html lang=\"es\"><head><meta charset=\"utf-8\"><title>$title</title><meta name=\"description\" content=\"Descripción de $title\">"
            . "<meta name=\"viewport\" content=\"width=device-width\"><meta property=\"og:image\" content=\"https://sitio.test/og.png\">$head</head><body><h1>$title</h1><p>$text</p>$body</body></html>"];
    }

    #[Test]
    public function the_site_audit_finds_repeated_and_broken_pages(): void
    {
        $links = fn(string ...$to) => implode('', array_map(fn($t) => "<a href=\"$t\">x</a>", $to));
        $this->web = [
            'https://sitio.test' => $this->page('Portada', $links('/servicios', '/contacto/', '/roto', '/contacto?utm_source=x', '/wp-admin/', 'mailto:a@b.co', 'https://otro.test/')),
            'https://sitio.test/robots.txt' => [200, "User-agent: *\nDisallow: /privado\nSitemap: https://sitio.test/mapa.xml", ['content-type' => 'text/plain']],
            'https://sitio.test/mapa.xml' => [200, '<?xml version="1.0"?><urlset xmlns="x"><url><loc>https://sitio.test/oculta</loc></url><url><loc>https://sitio.test/servicios</loc></url></urlset>', ['content-type' => 'application/xml']],
            'https://sitio.test/servicios' => $this->page('Servicios', $links('/roto', '/archivo.pdf') . '<img src="/a.jpg"><img src="/b.jpg" alt="">'),
            'https://sitio.test/contacto/' => $this->page('Servicios', '<script src="http://inseguro.test/a.js"></script>'),
            'https://sitio.test/oculta' => $this->page('Oculta', '', '<meta name="robots" content="noindex">'),
        ];
        $this->web['https://sitio.test/'] = $this->web['https://sitio.test'];

        $site = new SiteAudit($this->db);
        $scan = $site->create('https://sitio.test', 10);
        for ($i = 0; $i < 20 && $scan['status'] !== 'completed'; $i++) {
            $scan = $site->step($scan['id']);
            $this->assertNotSame('failed', $scan['status'], (string) $scan['error']);
        }
        $this->assertSame('completed', $scan['status']);
        $codes = [];
        foreach ($scan['result']['pages'] as $p) $codes[parse_url($p['url'], PHP_URL_PATH) ?: '/'] = array_keys($p['issues']);
        $this->assertEqualsCanonicalizing(['/', '/servicios', '/contacto/', '/roto', '/oculta'], array_keys($codes), 'cada página una vez, sin el panel ni otros sitios');
        $this->assertSame(['broken_page'], $codes['/roto']);
        $this->assertSame(['noindex_listed'], $codes['/oculta']);
        $this->assertContains('mixed_content', $codes['/contacto/']);
        $this->assertContains('title_duplicate', $codes['/contacto/']);
        $this->assertContains('title_duplicate', $codes['/servicios']);
        $this->assertContains('alt_missing', $codes['/servicios'], 'alt="" es decorativa; sin alt, no');
        $this->assertContains('broken_links', $codes['/servicios']);
        $broken = array_column($scan['result']['broken'], 'status', 'url');
        $this->assertSame(404, $broken['https://sitio.test/roto']);
        $this->assertSame(404, $broken['https://sitio.test/archivo.pdf'], 'un PDF roto también cuenta');
        $this->assertTrue($scan['summary']['hasSitemap']);
        $this->assertFalse($scan['summary']['soft404']);

        $token = $site->share($scan['id'], true)['shareToken'];
        $this->assertArrayNotHasKey('shareToken', $site->getShared($token));
        $site->share($scan['id'], false);
        $this->assertNull($site->getShared($token));
    }

    #[Test]
    public function a_site_that_blocks_us_is_not_reported_as_broken(): void
    {
        [$page, $links] = SiteAudit::inspect('https://sitio.test/a', ['statusCode' => 403, 'body' => 'Forbidden', 'headers' => [], 'finalUrl' => 'https://sitio.test/a', 'ttfb' => 100], new RobotsTxt(''), true);
        $this->assertSame(['unverified'], array_keys($page['issues']));
        $this->assertSame([], $links);

        $site = new SiteAudit($this->db);
        $scan = $site->create('https://caido.test', 10);
        $this->web = ['https://caido.test' => [0, '']];
        $scan = $site->step($scan['id']);
        $this->assertSame('failed', $scan['status']);
        $this->assertNotSame('', (string) $scan['error']);
    }

    #[Test]
    public function the_same_page_written_differently_is_one_page(): void
    {
        $key = SiteAudit::key('https://www.Sitio.test/a/?b=1&utm_source=x');
        foreach (['http://sitio.test/a?b=1', 'https://sitio.test/a/?gclid=9&b=1'] as $same) $this->assertSame($key, SiteAudit::key($same));
        $this->assertNotSame($key, SiteAudit::key('https://sitio.test/a?b=2'));
    }

    // ─── Propuesta ──────────────────────────────────────────────────────

    #[Test]
    public function the_proposal_starts_from_the_report_and_keeps_what_was_sent(): void
    {
        $lead = ['leadName' => 'Ana', 'leadCompany' => 'Cliente SAS'];
        $id = $this->saveAudit(['security' => ['https_redirect' => 0, 'spf' => 0, 'dmarc' => 100]], 'es', $lead);
        $prop = new Proposal($this->db);
        $draft = $prop->draft($id);
        $this->assertSame('Cliente SAS', $draft['client']);
        $this->assertCount(2, $draft['items']);
        $this->assertGreaterThanOrEqual(1, count($draft['lines']));
        $this->assertNull($prop->get($id));

        $saved = $prop->save($id, ['score' => 100, 'terms' => 'Pago anticipado', 'title' => str_repeat('x', 500),
            'lines' => [['concept' => 'Mensual', 'price' => '1.200.000', 'period' => 'month'], ['concept' => 'Extra', 'price' => 'Cotizar', 'period' => 'month'],
                ['concept' => 'Arranque', 'price' => '97,50', 'period' => 'once'], ['concept' => '', 'price' => 5], 'basura']] + $draft);
        $this->assertSame($draft['score'], $saved['data']['score'], 'la nota la pone el informe');
        $this->assertSame(200, mb_strlen($saved['data']['title']));
        $this->assertEquals([['period' => 'month', 'total' => 1200000, 'open' => true], ['period' => 'once', 'total' => 97.5, 'open' => false]], $saved['data']['totals']);

        $token = $prop->share($id, true)['token'];
        $shared = $prop->getShared($token);
        $this->assertSame(['domain', 'updatedAt', 'data'], array_keys($shared));
        $this->db->execute('UPDATE audits SET result_json = ? WHERE id = ?', [JsonStore::encode($this->fakeResult($id, ['security' => ['spf' => 100]])), $id]);
        $this->assertSame($shared['data']['score'], $prop->getShared($token)['data']['score'], 'lo enviado no cambia');

        $other = $this->saveAudit(['security' => ['spf' => 0]]);
        $this->assertSame('Pago anticipado', $prop->draft($other)['terms'], 'las condiciones se recuerdan');
        $this->assertSame('', $prop->draft($this->saveAudit(['security' => ['spf' => 0]], 'en'))['terms'], 'pero no en otro idioma');
        $prop->share($id, false);
        $this->assertNull($prop->getShared($token));
        $this->assertNull($prop->save('no-existe', []));
    }

    #[Test]
    public function prices_are_read_as_people_write_them(): void
    {
        foreach (['97' => 97.0, '$ 97,50' => 97.5, '1.200.000' => 1200000.0, '1,200.50' => 1200.5, '1.200' => 1200.0, 'USD 1200/mes' => 1200.0, 'Cotizar' => null, '' => null] as $text => $value) {
            $this->assertSame($value, Proposal::number((string) $text), (string) $text);
        }
    }

    // ─── Textos del análisis en curso ───────────────────────────────

    #[Test]
    public function a_failed_scan_is_explained_in_the_language_of_whoever_reads_it(): void
    {
        $id = AuditOrchestrator::generateUuid();
        QueueManager::enqueue($id, 'https://lento.test', ['lang' => 'es', 'leadEmail' => 'ana@cliente.test', 'leadName' => 'Ana'], '203.0.113.7');
        $this->assertSame($id, QueueManager::dequeueNext()['audit_id']);
        $this->db->execute('UPDATE audit_jobs SET started_at = ?', [date('Y-m-d H:i:s', time() - 3600)]);
        // El cron lo da por muerto y no sabe en qué idioma mira cada persona.
        Translator::setLang('en');
        $this->assertSame(1, QueueManager::reapStaleRunning());

        $this->assertStringContainsString('took too long', AuditProgress::get($id)['error']);
        Translator::setLang('es');
        $this->assertStringContainsString('tardó demasiado', AuditProgress::get($id)['error']);
        $this->assertNull(QueueManager::findRecentFailure('https://lento.test'), 'el fallo es nuestro: se puede volver a pedir');

        $this->assertSame(1, LeadNotifier::sweepFailed());
        Outbox::flush();
        $mail = json_encode($this->sent, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('tardó demasiado', $mail);
        $this->assertStringNotContainsString('@scan', $mail);
    }

    #[Test]
    public function a_recent_failure_is_only_reused_in_the_same_language(): void
    {
        $id = AuditOrchestrator::generateUuid();
        QueueManager::enqueue($id, 'https://caido.test', ['lang' => 'es', 'leadName' => 'x","lang":"en'], '203.0.113.7');
        QueueManager::markFailed($id, 'El sitio respondió con una página vacía.');
        $this->assertSame('El sitio respondió con una página vacía.', QueueManager::findRecentFailure('https://caido.test', 'es'));
        $this->assertNull(QueueManager::findRecentFailure('https://caido.test', 'en'));

        QueueManager::markFailed($id, QueueManager::FAIL_INTERNAL);
        $this->assertStringContainsString('error al analizar', QueueManager::findRecentFailure('https://caido.test', 'es'));
        foreach ([QueueManager::FAIL_STALE, QueueManager::FAIL_SAVE, QueueManager::FAIL_RESTORED, QueueManager::FAIL_ATTEMPTS] as $ours) {
            QueueManager::markFailed($id, $ours);
            $this->assertNull(QueueManager::findRecentFailure('https://caido.test', 'es'), $ours);
            foreach (['es', 'en'] as $lang) {
                Translator::setLang($lang);
                $this->assertStringStartsNotWith('scan.', QueueManager::errorText($ours));
            }
            Translator::setLang('es');
        }
    }

    #[Test]
    public function every_scan_step_has_a_text_in_both_languages(): void
    {
        $id = AuditOrchestrator::generateUuid();
        foreach ([...AuditProgress::STEPS, null] as $step) {
            if ($step === null) AuditProgress::queued($id, 1, 1);
            else AuditProgress::update($id, ['status' => 'running', 'currentStep' => $step, 'completedSteps' => 1, 'totalSteps' => 12, 'startedAt' => time()]);
            $texts = [];
            foreach (['es', 'en'] as $lang) {
                Translator::setLang($lang);
                $texts[] = AuditProgress::get($id)['currentLabel'];
            }
            $this->assertCount(2, array_unique($texts), (string) $step);
            $this->assertNotContains($step, $texts);
        }
    }

    #[Test]
    public function a_scan_cut_by_an_update_is_repeated_instead_of_saved(): void
    {
        $this->web['https://sitio.test/'] = [200, '<html lang="es"><head><title>Un sitio de prueba</title></head><body><h1>Hola</h1></body></html>'];
        $start = new ReflectionProperty(QueueManager::class, 'startVersion');

        foreach (['https://sitio.test/', 'https://caido.test/'] as $url) {
            $id = AuditOrchestrator::generateUuid();
            QueueManager::enqueue($id, $url, ['lang' => 'es'], '203.0.113.7');
            $job = QueueManager::dequeueNext();
            $start->setValue(null, '0.0.1'); // empezó con otra versión
            try {
                QueueManager::processJob($job);
            } finally {
                $start->setValue(null, null);
            }
            $row = $this->db->queryOne('SELECT * FROM audit_jobs WHERE audit_id = ?', [$id]);
            $this->assertSame('queued', $row['status'], $url);
            $this->assertSame(0, (int) $row['attempts'], 'la actualización no gasta un intento');
            $this->assertSame('queued', AuditProgress::get($id)['status']);
            $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM audits WHERE id = ?', [$id]));

            // La versión nueva lo saca de la cola y termina el trabajo.
            QueueManager::processJob(QueueManager::dequeueNext());
            $row = $this->db->queryOne('SELECT * FROM audit_jobs WHERE audit_id = ?', [$id]);
            $this->assertSame($url === 'https://sitio.test/' ? 'completed' : 'failed', $row['status'], $url);
        }
    }

    // ─── Textos públicos por idioma ──────────────────────────────────

    #[Test]
    public function public_texts_never_mix_two_languages(): void
    {
        PublicTexts::reset();
        $this->assertSame('Auditar Mi Sitio Gratis', PublicTexts::get('home_form_button_text', 'es'));
        $this->assertSame('Audit My Site for Free', PublicTexts::get('home_form_button_text', 'en'));

        // Una instalación de antes: un texto propio, uno de fábrica viejo y una marca.
        $this->db->setting('home_hero_headline', 'Revisa gratis la salud de tu sitio');
        $this->db->setting('home_form_microcopy', 'Sin instalar nada · 100% externo · Resultados en 30 seg');
        $this->db->setting('header_external_text', 'agencia.test');
        $this->db->setting('footer_tagline', '');
        $this->db->setting('sales_messages', json_encode(['seo' => 'Te ponemos en Google con nuestro plan', 'mobile' => '']));
        PublicTexts::reset();
        $es = PublicTexts::all('es');
        $en = PublicTexts::all('en');
        $this->assertSame('Revisa gratis la salud de tu sitio', $es['home_hero_headline']);
        $this->assertStringContainsString('Audit of Your', $en['home_hero_headline']);
        $this->assertStringContainsString('1 o 2 minutos', $es['home_form_microcopy']);
        $this->assertStringContainsString('1 or 2 minutes', $en['home_form_microcopy']);
        $this->assertSame(['agencia.test', 'agencia.test'], [$es['header_external_text'], $en['header_external_text']]);
        $this->assertSame(['', ''], [$es['footer_tagline'], $en['footer_tagline']]);
        $this->assertSame('Te ponemos en Google con nuestro plan', $es['sales_seo']);
        $this->assertStringStartsWith('We configure', $en['sales_seo']);
        $this->assertStringStartsWith('Aseguramos', $es['sales_mobile']);

        // Lo que se guarda en un idioma no toca el otro, ni las claves de antes.
        PublicTexts::save('en', ['home_hero_headline' => 'Is your site healthy?', 'cta_title' => '', 'footer_tagline' => 'WordPress people']);
        $this->assertSame('Is your site healthy?', PublicTexts::get('home_hero_headline', 'en'));
        $this->assertSame('All these problems have a solution', PublicTexts::get('cta_title', 'en'));
        $this->assertSame('WordPress people', PublicTexts::get('footer_tagline', 'en'));
        $this->assertSame('agencia.test', PublicTexts::get('header_external_text', 'en'));
        $this->assertSame('Revisa gratis la salud de tu sitio', PublicTexts::get('home_hero_headline', 'es'));
        $this->assertSame('', PublicTexts::get('footer_tagline', 'es'));
        $this->assertSame('Revisa gratis la salud de tu sitio', $this->db->scalar("SELECT value FROM settings WHERE `key` = 'home_hero_headline'"));
    }

    #[Test]
    public function a_report_opens_in_the_language_it_was_written_in(): void
    {
        PublicTexts::reset();
        PublicTexts::save('en', ['sales_seo' => 'We take you to page one.']);
        Translator::setLang('es');
        // Hasta la 2.7.1 la columna decía 'en' en todos los informes.
        $spanish = PublicReport::open($this->fakeResult('r-es', ['seo' => ['title' => 0], 'mobile' => ['viewport' => 0]], 'es'), 'en', [], true);
        $english = PublicReport::open($this->fakeResult('r-en', ['seo' => ['title' => 0], 'mobile' => ['viewport' => 0]], 'en'), 'en', [], true);
        $this->assertSame(['es', 'en'], [$spanish['lang'], $english['lang']]);
        $this->assertStringStartsWith('Configuramos', $spanish['modules'][0]['salesMessage']);
        $this->assertSame('We take you to page one.', $english['modules'][0]['salesMessage']);
        $this->assertSame('es', Translator::getLang());
    }

    // ─── Tareas de mantenimiento ────────────────────────────────────────

    #[Test]
    public function maintenance_runs_one_overdue_task_at_a_time(): void
    {
        foreach (['update-vulnerabilities', 'vacuum', 'refresh-plugin-vault'] as $task) CronHealth::markRun($task);
        $this->db->setting('backup_auto_days', '0');
        $this->db->execute('INSERT INTO rate_limits (ip_address, endpoint, request_time) VALUES (?, ?, ?)', ['x', 'viejo#1', date('Y-m-d H:i:s', time() - 9000)]);

        QueueManager::enqueue('11111111-1111-4111-8111-111111111111', 'https://a.test', [], 'x');
        $this->assertNull(Housekeeping::tick(), 'con análisis esperando no se hace nada');
        $this->db->execute('DELETE FROM audit_jobs');

        $this->assertSame('cleanup', Housekeeping::tick());
        $this->assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM rate_limits WHERE endpoint = 'viejo#1'"));
        $this->assertStringContainsString('errors=0', (string) CronHealth::getLastRun('cleanup')['note']);
        $this->assertNull(Housekeeping::tick(), 'ya está hecha');
    }

    #[Test]
    public function other_tasks_do_not_alarm_while_the_queue_cron_runs(): void
    {
        $this->assertFalse(CronHealth::summary()['overallOk'], 'sin el cron de la cola no se hace nada');
        CronHealth::markRun('drain-queue');
        $s = CronHealth::summary();
        $this->assertTrue($s['overallOk'], 'la cola lanza las demás');
        $this->assertGreaterThan(0, $s['counts']['never']);
        $this->db->setting('cron_last_run_cleanup', json_encode(['at' => date('c', time() - 20 * 86400)]));
        $this->assertFalse(CronHealth::summary()['overallOk'], 'una tarea que dejó de hacerse sí avisa');
    }

    #[Test]
    public function automatic_backups_have_their_own_retention(): void
    {
        $dir = sys_get_temp_dir() . '/bk-' . bin2hex(random_bytes(4));
        mkdir($dir);
        Backup::useDir($dir);
        try {
            foreach (['cleanup', 'update-vulnerabilities', 'vacuum', 'refresh-plugin-vault'] as $task) CronHealth::markRun($task);
            $this->assertSame(7, Housekeeping::backupDays());
            $this->assertSame('backup', Housekeeping::tick());
            $this->assertNull(Housekeeping::tick(), 'hasta dentro de una semana no toca otra');
            $this->assertSame(['auto'], array_column(Backup::list(), 'kind'));

            foreach (range(1, 6) as $i) touch("$dir/auto-2026010{$i}_000000.db.gz", time() - $i * 86400);
            touch("$dir/20260101_000000.db.gz", time() - 90 * 86400);
            Backup::rotate();
            $kinds = array_count_values(array_column(Backup::list(), 'kind'));
            $this->assertSame(Backup::AUTO_KEEP, $kinds['auto']);
            $this->assertSame(1, $kinds['manual'], 'las hechas a mano no las borran las automáticas');
        } finally {
            Backup::useDir(null);
            BackupFixtures::removeDir($dir);
        }
    }
}
