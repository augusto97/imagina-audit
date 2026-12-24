<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;

/**
 * Contactos, permisos de lectura, límites y cola. Los mismos casos corren en
 * SQLite y en MySQL/MariaDB: cada clase que use el trait prepara $this->db.
 */
trait LeadPrivacyCases
{
    private Database $db;

    /** Informe con análisis interno, como lo deja el escaneo. */
    private function report(string $id): array
    {
        $metric = fn(string $mid, int $score) => Scoring::createMetric($mid, "Nombre $mid", 'valor-secreto', 'visible-secreto', $score, "desc-secreta $mid", 'rec-secreta', 'sol-secreta', ['plugins' => ['detalle-secreto']]);
        $module = fn(string $mid, array $metrics) => ['id' => $mid, 'name' => "Módulo $mid", 'icon' => 'x', 'score' => 1, 'level' => 'critical', 'weight' => 0.1, 'metrics' => $metrics, 'summary' => 'resumen-secreto 10/100', 'salesMessage' => 'venta-secreta'];
        return [
            'id' => $id, 'url' => 'https://ejemplo.test', 'domain' => 'ejemplo.test', 'timestamp' => date('c'), 'scanDurationMs' => 1200,
            'globalScore' => 40, 'globalLevel' => 'critical', 'totalIssues' => ['critical' => 1, 'warning' => 1, 'good' => 1], 'isWordPress' => true,
            'modules' => [
                $module('security', array_map(fn($i) => $metric("s$i", 10), range(1, 8))),
                $module('seo', [$metric('title', 60), $metric('h1', 100)]),
                $module('wp_internal', [$metric('db_interno', 5)]),
            ],
            'economicImpact' => ['estimatedMonthlyLoss' => 99, 'currency' => 'USD', 'explanation' => 'impacto-secreto'],
            'solutionMap' => [
                ['problem' => 'Nombre db_interno: desc-secreta db_interno', 'level' => 'critical', 'solution' => 'x', 'includedInPlan' => 'Basic'],
                ['problem' => 'Nombre s1: desc-secreta s1', 'level' => 'critical', 'solution' => 'x', 'includedInPlan' => 'Basic', 'moduleId' => 'security'],
            ],
            'techStack' => ['cms' => ['tech-secreta']],
        ];
    }

    private function seedAudit(array $row = []): string
    {
        $id = $row['id'] ?? AuditOrchestrator::generateUuid();
        $row += [
            'id' => $id, 'url' => 'https://ejemplo.test', 'domain' => 'ejemplo.test', 'global_score' => 40, 'global_level' => 'critical',
            'is_wordpress' => 1, 'scan_duration_ms' => 1200, 'result_json' => JsonStore::encode($this->report($id)),
            'waterfall_json' => JsonStore::encode(['waterfall' => [['url' => 'https://ejemplo.test/a.js']]]),
            'lang' => 'es', 'ip_address' => '203.0.113.7', 'created_at' => date('Y-m-d H:i:s'),
        ];
        $cols = array_keys($row);
        $this->db->execute(
            'INSERT INTO audits (`' . implode('`, `', $cols) . '`) VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')',
            array_values($row)
        );
        return $id;
    }

    private function audit(string $id): array
    {
        return $this->db->queryOne('SELECT * FROM audits WHERE id = ?', [$id]) ?? [];
    }

    private function lead(string $email = '', string $name = '', string $phone = ''): array
    {
        return LeadCapture::clean(['leadEmail' => $email, 'leadName' => $name, 'leadWhatsapp' => $phone]);
    }

    // ─── Qué se puede ver ───────────────────────────────────────────────

    #[Test]
    public function gated_report_without_contact_only_carries_the_teaser(): void
    {
        $this->db->setting('lead_capture_mode', 'gated');
        $row = $this->audit($this->seedAudit());
        $seen = PublicReport::forViewer(Scoring::recalculate(JsonStore::decode($row['result_json'])), $row, false);

        $json = json_encode($seen);
        $this->assertStringNotContainsString('secret', $json, 'ningún contenido del informe viaja en el adelanto');
        $this->assertStringNotContainsString('interno', $json);
        $this->assertTrue($seen['locked']);
        $this->assertFalse($seen['_leadCaptured']);
        $this->assertSame(['security', 'seo'], array_column($seen['modules'], 'id'));
        $this->assertSame(8, $seen['totalIssues']['critical'] + 0);
        $this->assertCount(5, array_merge(...array_column($seen['modules'], 'metrics')), 'como mucho cinco títulos');
        $this->assertSame([], $seen['solutionMap']);
    }

    #[Test]
    public function contact_or_owner_opens_the_report_but_never_the_internal_module(): void
    {
        $this->db->setting('lead_capture_mode', 'gated');
        $row = $this->audit($this->seedAudit());
        $full = JsonStore::decode($row['result_json']);
        foreach ([[['lead_email' => 'a@b.co'] + $row, false], [$row, true]] as [$r, $privileged]) {
            $seen = PublicReport::forViewer($full, $r, $privileged);
            $this->assertFalse($seen['locked']);
            $this->assertStringContainsString('valor-secreto', json_encode($seen));
            $this->assertStringNotContainsString('interno', json_encode($seen));
            $this->assertCount(1, $seen['solutionMap']);
        }
        $this->db->setting('lead_capture_mode', 'upfront');
        $open = PublicReport::forViewer($full, $row, false);
        $this->assertFalse($open['locked']);
        $this->assertStringNotContainsString('interno', json_encode($open));
    }

    #[Test]
    public function name_alone_counts_only_when_nothing_else_is_required(): void
    {
        $this->assertFalse(LeadCapture::isCaptured(['lead_name' => 'Ana']));
        $this->db->setting('lead_gate_require_email', '0');
        $this->assertTrue(LeadCapture::isCaptured(['lead_name' => 'Ana']));
        $this->assertFalse(LeadCapture::isCaptured(['lead_name' => ' ']));
        $this->assertTrue(LeadCapture::isCaptured(['lead_whatsapp' => '+57 300']));
    }

    // ─── Contactos ──────────────────────────────────────────────────────

    #[Test]
    public function a_captured_contact_is_never_overwritten(): void
    {
        $id = $this->seedAudit(['lead_name' => 'Solo nombre']);
        $this->assertTrue(LeadCapture::store($this->db, $id, $this->lead('ana@cliente.co', 'Ana')));
        $this->assertFalse(LeadCapture::store($this->db, $id, $this->lead('otro@mal.co', 'Intruso')));
        $this->assertSame('ana@cliente.co', $this->audit($id)['lead_email']);
        $this->assertSame('Ana', $this->audit($id)['lead_name']);

        $deleted = $this->seedAudit(['is_deleted' => 1]);
        $this->assertFalse(LeadCapture::store($this->db, $deleted, $this->lead('ana@cliente.co')));
    }

    #[Test]
    public function contact_data_is_trimmed_to_the_column_and_has_no_line_breaks(): void
    {
        $lead = LeadCapture::clean([
            'leadName' => "x\n.\r\nMAIL FROM:<a@b.c>\u{2028}" . str_repeat('ñ', 900_000),
            'leadEmail' => ['no', 'texto'], 'leadWhatsapp' => str_repeat('9', 500), 'leadCompany' => "\xC3\x28 roto",
        ]);
        $this->assertDoesNotMatchRegularExpression('/[\r\n\x{2028}]/u', $lead['leadName']);
        $this->assertSame(255, mb_strlen($lead['leadName']));
        $this->assertSame('', $lead['leadEmail']);
        $this->assertSame(64, strlen($lead['leadWhatsapp']));
        $this->assertTrue(mb_check_encoding($lead['leadCompany'], 'UTF-8'));
        $id = $this->seedAudit();
        $this->assertTrue(LeadCapture::store($this->db, $id, $lead));
        $this->assertFalse(LeadCapture::validEmail(str_repeat('a', 250) . '@b.co'));
    }

    // ─── Informes en caché ──────────────────────────────────────────────

    #[Test]
    public function second_visitor_gets_their_own_row(): void
    {
        $id = $this->seedAudit(['lead_email' => 'ana@cliente.co', 'lead_name' => 'Ana', 'score_rev' => 'rev1']);
        $original = AuditCache::find($this->db, 'https://ejemplo.test', 'es', 86400, false, null);
        $this->assertSame($id, $original['id']);

        $beto = $this->lead('beto@otro.co', 'Beto', '+57 300 123');
        $this->assertNull(AuditCache::ownRow($this->db, $original, $beto, false, null, '198.51.100.9'));
        $copy = AuditCache::copy($this->db, $original, JsonStore::decode($original['result_json']), $beto, null, null, '198.51.100.9');

        $a = $this->audit($id);
        $b = $this->audit($copy);
        $this->assertSame('ana@cliente.co', $a['lead_email'], 'el primer contacto sigue intacto');
        $this->assertSame(['beto@otro.co', 'Beto', '+57 300 123', $id, 'es', 'rev1'], [$b['lead_email'], $b['lead_name'], $b['lead_whatsapp'], $b['source_audit_id'], $b['lang'], $b['score_rev']]);
        $this->assertSame($a['waterfall_json'], $b['waterfall_json']);
        $result = JsonStore::decode($b['result_json']);
        $this->assertSame($copy, $result['id']);
        $this->assertStringNotContainsString('interno', json_encode($result), 'el análisis interno no pasa a otra persona');

        // La copia no alarga la vida del resultado ni se vuelve a copiar.
        $this->assertSame($id, AuditCache::find($this->db, 'https://ejemplo.test', 'es', 86400, false, null)['id']);
        $this->assertSame($copy, AuditCache::ownRow($this->db, $original, $beto, false, null, '198.51.100.9')['id']);
    }

    #[Test]
    public function a_row_is_reused_only_by_its_owner(): void
    {
        $id = $this->seedAudit();
        $original = AuditCache::find($this->db, 'https://ejemplo.test', 'es', 86400, false, null);
        $none = $this->lead();
        $this->assertSame($id, AuditCache::ownRow($this->db, $original, $none, false, null, '203.0.113.7')['id'], 'misma IP y aún sin contacto');
        $this->assertNull(AuditCache::ownRow($this->db, $original, $none, false, null, '198.51.100.9'));
        $this->assertSame($id, AuditCache::ownRow($this->db, $original, $none, true, null, '198.51.100.9')['id'], 'el admin sin datos ve el original');
        $this->assertNull(AuditCache::ownRow($this->db, $original, $this->lead('c@d.co'), true, null, '198.51.100.9'), 'el admin con un contacto nuevo crea fila');
        $this->assertNull(AuditCache::ownRow($this->db, $original, $none, false, 5, '203.0.113.7'), 'una cuenta no se apropia de la fila anónima');

        LeadCapture::store($this->db, $id, $this->lead('ana@cliente.co'));
        $original = $this->audit($id);
        $this->assertNull(AuditCache::ownRow($this->db, $original, $none, false, null, '203.0.113.7'), 'ya es de otra persona de la misma oficina');
        $this->assertSame($id, AuditCache::ownRow($this->db, $original, $this->lead('ANA@cliente.co'), false, null, '203.0.113.7')['id']);
    }

    #[Test]
    public function cache_never_crosses_accounts_languages_or_deleted_rows(): void
    {
        $find = fn(?int $user, bool $admin = false, string $lang = 'es') => AuditCache::find($this->db, 'https://ejemplo.test', $lang, 86400, $admin, $user)['id'] ?? null;
        $mine = $this->seedAudit(['user_id' => 7]);
        $this->seedAudit(['is_deleted' => 1]);
        $this->seedAudit(['created_at' => date('Y-m-d H:i:s', time() - 90000)]);
        $this->assertNull($find(null));
        $this->assertNull($find(8));
        $this->assertSame($mine, $find(7));
        $this->assertSame($mine, $find(null, true));
        $this->assertNull($find(null, true, 'en'));
    }

    // ─── Límites ────────────────────────────────────────────────────────

    #[Test]
    public function limits_count_only_what_was_allowed(): void
    {
        for ($i = 1; $i <= 3; $i++) $this->assertTrue(RateLimiter::allow('prueba', '203.0.113.7', 3));
        for ($i = 1; $i <= 9; $i++) $this->assertFalse(RateLimiter::allow('prueba', '203.0.113.7', 3));
        $this->assertSame(3, RateLimiter::count('prueba', '203.0.113.7'), 'insistir no alarga la espera');
        $this->assertTrue(RateLimiter::allow('prueba', '203.0.113.8', 3), 'otra IP no se ve afectada');
        $this->assertTrue(RateLimiter::allow('prueba-larga', '203.0.113.7', 3), 'ni otro límite con prefijo parecido');

        $this->db->execute('UPDATE rate_limits SET request_time = ?', [date('Y-m-d H:i:s', time() - 1000)]);
        $this->assertFalse(RateLimiter::allow('prueba', '203.0.113.7', 3, 3600));
        $this->assertTrue(RateLimiter::allow('prueba', '203.0.113.7', 3, 900), 'fuera de la ventana ya no cuenta');
        RateLimiter::clear('prueba', '203.0.113.7');
        $this->assertSame(0, RateLimiter::count('prueba', '203.0.113.7'));
    }

    #[Test]
    public function ipv6_is_limited_by_network(): void
    {
        $this->assertTrue(RateLimiter::allow('v6', '2001:db8:1:2::1', 1));
        $this->assertFalse(RateLimiter::allow('v6', '2001:db8:1:2:ffff::9', 1));
        $this->assertTrue(RateLimiter::allow('v6', '2001:db8:1:3::1', 1));
        $this->assertTrue(RateLimiter::allow('v6', '::ffff:203.0.113.1', 1));
        $this->assertTrue(RateLimiter::allow('v6', '::ffff:203.0.113.2', 1));
    }

    #[Test]
    public function password_attempts_are_slowed_and_capped(): void
    {
        foreach (['login_attempts', 'user_login_attempts'] as $table) {
            $t = new LoginThrottle($this->db, $table, '203.0.113.7', 'a@b.co');
            $this->assertSame(0, $t->begin()['wait']);
            $this->assertSame(0, $t->begin()['wait']);
            $third = $t->begin();
            $this->assertGreaterThan(0, $third['wait']);
            $this->assertFalse($third['blocked']);
            $this->assertSame(2, (int) $this->db->scalar("SELECT COUNT(*) FROM $table"), 'un intento frenado no cuenta');

            for ($i = 0; $i < 13; $i++) {
                $this->db->execute("INSERT INTO $table (ip_address, attempted_at) VALUES (?, ?)", ['203.0.113.7', date('Y-m-d H:i:s', time() - 400)]);
            }
            $this->assertTrue($t->begin()['blocked']);
            $t->succeed();
            $this->assertSame(0, $t->begin()['wait']);
        }
    }

    #[Test]
    public function password_attempts_from_one_ipv6_network_add_up(): void
    {
        foreach (range(1, 3) as $i) $last = (new LoginThrottle($this->db, 'login_attempts', "2001:db8:1:2::$i"))->begin();
        $this->assertGreaterThan(0, $last['wait'], 'cambiar de dirección dentro de la misma red no da intentos nuevos');
        $this->assertSame(0, (new LoginThrottle($this->db, 'login_attempts', '2001:db8:1:3::1'))->begin()['wait']);
    }

    #[Test]
    public function queued_audits_count_against_the_monthly_quota(): void
    {
        foreach ([['queued', 7], ['running', 7], ['failed', 7], ['queued', 8], ['queued', null]] as [$status, $user]) {
            $id = AuditOrchestrator::generateUuid();
            QueueManager::enqueue($id, 'https://ejemplo.test', ['userId' => $user, 'lang' => 'es'], '203.0.113.7');
            $this->db->execute('UPDATE audit_jobs SET status = ?, started_at = ? WHERE audit_id = ?', [$status, date('Y-m-d H:i:s'), $id]);
        }
        $this->assertSame(2, UserAuth::pendingAuditCount(7));
        $this->assertSame(['used' => 2, 'limit' => 3, 'remaining' => 1, 'unlimited' => false], UserAuth::quota(7, 3));
        $this->assertSame(0, UserAuth::quota(7, 2)['remaining']);
    }

    // ─── Segundo paso del admin ─────────────────────────────────────────

    private function enable2fa(): string
    {
        $secret = Totp::generateSecret();
        $this->db->setting('admin_password_hash', 'hash');
        $this->db->setting('admin_2fa_enabled', '1');
        $this->db->setting('admin_2fa_secret', $secret);
        $this->db->setting('admin_2fa_recovery_codes', json_encode(array_map([Totp::class, 'hashRecoveryCode'], ['AAAA111122', 'BBBB333344'])));
        unset($_COOKIE['ia_admin_device']);
        return $secret;
    }

    private function goodCode(string $secret): string
    {
        return Totp::generateCode($secret, intdiv(time(), 30));
    }

    private function wrongCode(string $secret): string
    {
        $good = array_map(fn($d) => Totp::generateCode($secret, intdiv(time(), 30) + $d), range(-3, 3));
        for ($i = 0; ; $i++) if (!in_array($code = sprintf('%06d', $i), $good, true)) return $code;
    }

    #[Test]
    public function two_factor_blocks_an_ip_after_five_failures(): void
    {
        $secret = $this->enable2fa();
        for ($i = 0; $i < 5; $i++) $this->assertSame(0, AdminTwoFactor::attempt($this->db, $this->wrongCode($secret), '203.0.113.7')['wait']);
        $blocked = AdminTwoFactor::attempt($this->db, $this->goodCode($secret), '203.0.113.7');
        $this->assertFalse($blocked['ok'], 'ni siquiera el código correcto');
        $this->assertSame(900, $blocked['wait']);
        $this->assertTrue(AdminTwoFactor::attempt($this->db, $this->goodCode($secret), '198.51.100.9')['ok'], 'el dueño entra desde otra IP');
    }

    #[Test]
    public function distributed_guessing_is_capped_without_locking_the_owner_out(): void
    {
        $secret = $this->enable2fa();
        for ($i = 0; $i < 20; $i++) AdminTwoFactor::attempt($this->db, $this->wrongCode($secret), "198.51.100.$i");
        $this->assertSame(3600, AdminTwoFactor::attempt($this->db, $this->goodCode($secret), '192.0.2.1')['wait'], 'nadie más prueba códigos esta hora');

        // Salida 1: código de recuperación, una sola vez.
        $this->assertSame(['ok' => true, 'recovery' => true, 'wait' => 0], AdminTwoFactor::attempt($this->db, 'aaaa 111122', '192.0.2.2'));
        $this->assertFalse(AdminTwoFactor::attempt($this->db, 'AAAA111122', '192.0.2.3')['ok']);

        // Salida 2: un navegador que ya había entrado.
        $_COOKIE['ia_admin_device'] = $this->deviceCookie(time() + 1000);
        $this->assertTrue(AdminTwoFactor::attempt($this->db, $this->goodCode($secret), '192.0.2.4')['ok']);
        $_COOKIE['ia_admin_device'] = $this->deviceCookie(time() - 1);
        $this->assertFalse(AdminTwoFactor::attempt($this->db, $this->goodCode($secret), '192.0.2.5')['ok'], 'caducada');

        // Al cambiar la contraseña, la cookie anterior deja de valer.
        $_COOKIE['ia_admin_device'] = $this->deviceCookie(time() + 1000);
        $this->db->setting('admin_password_hash', 'otro');
        $this->assertFalse(AdminTwoFactor::attempt($this->db, $this->goodCode($secret), '192.0.2.6')['ok']);
        unset($_COOKIE['ia_admin_device']);
    }

    private function deviceCookie(int $expires): string
    {
        $data = $expires . '.' . bin2hex(random_bytes(12));
        return $data . '.' . (new ReflectionMethod(AdminTwoFactor::class, 'sign'))->invoke(null, $this->db, $data);
    }

    // ─── Llamadas internas y cola ───────────────────────────────────────

    #[Test]
    public function self_call_tickets_expire_and_serve_one_purpose(): void
    {
        $ticket = SelfCall::ticket('drain');
        $this->assertTrue(SelfCall::verify('drain', $ticket));
        $this->assertFalse(SelfCall::verify('update-auto', $ticket));
        $this->assertFalse(SelfCall::verify('drain', substr($ticket, 0, -1) . (str_ends_with($ticket, '0') ? '1' : '0')));
        $this->assertFalse(SelfCall::verify('drain', null));
        $this->assertFalse(SelfCall::verify('drain', ['x']));
        $sign = new ReflectionMethod(SelfCall::class, 'sign');
        foreach ([time() - 1, time() + 9999] as $when) {
            $this->assertFalse(SelfCall::verify('drain', $when . '.' . $sign->invoke(null, 'drain', $when)));
        }
        $this->assertStringNotContainsString(QueueManager::ensureCronToken(), $ticket);
    }

    #[Test]
    public function a_forged_host_never_decides_where_the_app_connects(): void
    {
        $server = $_SERVER;
        $_SERVER = ['HTTP_HOST' => 'malo.test', 'SERVER_ADDR' => '127.0.0.9', 'SERVER_PORT' => '8080', 'SCRIPT_NAME' => '/audit/api/audit.php'] + $_SERVER;
        try {
            $this->assertSame(['base' => 'http://malo.test/audit', 'connect' => '127.0.0.9:8080', 'source' => 'servidor'], SelfCall::target());
            $_SERVER['HTTP_HOST'] = 'malo.test/x?y=';
            $this->assertStringNotContainsString('?', SelfCall::target()['base']);
            $this->db->setting('app_url', 'https://audit.ejemplo.test/');
            $this->assertSame(['base' => 'https://audit.ejemplo.test', 'connect' => null, 'source' => 'app_url'], SelfCall::target());
        } finally {
            $_SERVER = $server;
        }
    }

    #[Test]
    public function slots_never_exceed_the_limit(): void
    {
        $this->db->setting('audit_max_concurrent', '2');
        $ids = array_map(fn() => AuditOrchestrator::generateUuid(), range(1, 4));
        $this->assertTrue(QueueManager::reserveSlot($ids[0], 'https://a.test', [], '203.0.113.7'));
        QueueManager::enqueue($ids[1], 'https://b.test', [], '203.0.113.7');
        QueueManager::enqueue($ids[2], 'https://c.test', [], '203.0.113.7');
        $this->assertSame($ids[1], QueueManager::dequeueNext()['audit_id']);
        $this->assertNull(QueueManager::dequeueNext(), 'el comparador también ocupa hueco');
        $this->assertFalse(QueueManager::reserveSlot($ids[3], 'https://d.test', [], '203.0.113.7'));
        QueueManager::markCompleted($ids[0]);
        $this->assertSame($ids[2], QueueManager::dequeueNext()['audit_id']);
    }

    #[Test]
    public function restored_queue_does_not_block_new_visitors(): void
    {
        $this->db->setting('audit_max_concurrent', '1');
        [$old, $new] = [AuditOrchestrator::generateUuid(), AuditOrchestrator::generateUuid()];
        $this->assertTrue(QueueManager::reserveSlot($old, 'https://a.test', [], '203.0.113.7'));
        $this->db->execute('UPDATE audit_jobs SET created_at = ?', [date('Y-m-d H:i:s', time() - 60)]);
        QueueManager::enqueue($new, 'https://a.test', [], '203.0.113.7');
        $this->assertNull(QueueManager::dequeueNext());
        $this->assertSame(1, QueueManager::dropJobsBefore(date('Y-m-d H:i:s', time() - 30)));
        $this->assertSame($new, QueueManager::dequeueNext()['audit_id']);
        $this->assertNull(QueueManager::findRecentFailure('https://a.test'), 'no cuenta como fallo del sitio');
    }

    #[Test]
    public function saved_reports_keep_their_language(): void
    {
        $id = AuditOrchestrator::generateUuid();
        Translator::setLang('en');
        QueueManager::saveResult($this->report($id) + ['waterfall' => [1], 'extendedPerf' => []], ['lang' => 'es', 'leadEmail' => ''], '203.0.113.7');
        $row = $this->audit($id);
        $this->assertSame('es', $row['lang']);
        $this->assertNull($row['lead_email']);
        $this->assertArrayNotHasKey('waterfall', JsonStore::decode($row['result_json']));
        $this->assertSame([1], JsonStore::decode($row['waterfall_json'])['waterfall']);
    }

    // ─── Borrado y caducidad ────────────────────────────────────────────

    #[Test]
    public function deleting_a_report_removes_every_copy_of_the_contact(): void
    {
        $keep = $this->seedAudit();
        $gone = $this->seedAudit();
        foreach ([$keep, $gone] as $id) {
            QueueManager::enqueue($id, 'https://ejemplo.test', ['leadEmail' => "contacto@$id"], '203.0.113.7');
            QueueManager::markCompleted($id);
            $this->db->execute("INSERT INTO wp_snapshots (audit_id, snapshot_json) VALUES (?, 'x')", [$id]);
            $this->db->execute("INSERT INTO checklist_items (audit_id, metric_id) VALUES (?, 'ssl')", [$id]);
        }
        $this->assertSame(1, AuditData::delete($this->db, [$gone, $gone]));
        $this->assertSame(0, AuditData::delete($this->db, []));
        foreach (['audit_jobs', 'wp_snapshots', 'checklist_items'] as $t) {
            $this->assertSame([$keep], array_column($this->db->query("SELECT audit_id FROM $t"), 'audit_id'), $t);
        }

        // Borrado antiguo que dejó restos: los recoge la limpieza diaria.
        $this->db->execute('DELETE FROM audits WHERE id = ?', [$keep]);
        $this->db->execute('UPDATE audit_jobs SET completed_at = ?', [date('Y-m-d H:i:s', time() - 600)]);
        $waiting = AuditOrchestrator::generateUuid();
        QueueManager::enqueue($waiting, 'https://otro.test', [], '203.0.113.7');
        $this->assertSame(3, AuditData::sweepOrphans($this->db));
        $this->assertSame([$waiting], array_column($this->db->query('SELECT audit_id FROM audit_jobs'), 'audit_id'));
    }

    #[Test]
    public function old_ips_are_forgotten(): void
    {
        $old = $this->seedAudit(['created_at' => date('Y-m-d H:i:s', time() - 31 * 86400)]);
        $new = $this->seedAudit(['created_at' => date('Y-m-d H:i:s', time() - 29 * 86400)]);
        $this->assertSame(1, AuditData::forgetIps($this->db));
        $this->assertNull($this->audit($old)['ip_address']);
        $this->assertSame('203.0.113.7', $this->audit($new)['ip_address']);
    }
}
