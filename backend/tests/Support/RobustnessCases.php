<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;

/**
 * Lo que salió de la revisión de seguridad de la 2.10.1. Los mismos casos corren
 * en SQLite y en MySQL/MariaDB. Usa las ayudas de FeatureCases y de
 * PasswordResetCases.
 */
trait RobustnessCases
{
    // ─── Privacidad ─────────────────────────────────────────────────────

    #[Test]
    public function reports_of_a_deleted_account_are_not_reused_nor_listed(): void
    {
        $id = $this->saveAudit(['security' => ['ssl' => 90]]);
        $user = $this->client('borrada@cliente.test');
        $this->db->execute('UPDATE audits SET user_id = ? WHERE id = ?', [$user, $id]);
        UserAuth::deleteAccount($this->db, $user);

        $row = $this->db->queryOne('SELECT user_id, was_private FROM audits WHERE id = ?', [$id]);
        $this->assertNull($row['user_id']);
        $this->assertSame(1, (int) $row['was_private']);
        $this->assertNull(AuditCache::find($this->db, 'https://cliente.test', 'es', 86400, false, null), 'un visitante no recibe el informe privado');
    }

    #[Test]
    public function the_cache_tells_upper_and_lower_case_paths_apart(): void
    {
        $id = $this->saveAudit(['security' => ['ssl' => 90]]);
        $this->db->execute('UPDATE audits SET url = ? WHERE id = ?', ['https://cliente.test/Tienda', $id]);
        $this->assertNull(AuditCache::find($this->db, 'https://cliente.test/tienda', 'es', 86400, false, null));
        $this->assertSame($id, AuditCache::find($this->db, 'https://cliente.test/Tienda', 'es', 86400, false, null)['id'] ?? null);

        $user = $this->client('mayus@cliente.test');
        $this->db->execute('INSERT INTO projects (user_id, name, url, domain) VALUES (?, ?, ?, ?)', [$user, 'Tienda', 'https://cliente.test/Tienda', 'cliente.test']);
        $this->assertNull(Project::findMatchingProject($this->db, $user, 'https://cliente.test/tienda'));
        $this->assertNotNull(Project::findMatchingProject($this->db, $user, 'https://cliente.test/Tienda'));
    }

    // ─── Análisis interno ───────────────────────────────────────────────

    #[Test]
    public function the_internal_analysis_is_added_and_removed_without_scanning_again(): void
    {
        $id = $this->saveAudit(['security' => ['ssl' => 90], 'seo' => ['title' => 40]], 'en');
        $before = JsonStore::decode($this->db->scalar('SELECT result_json FROM audits WHERE id = ?', [$id]));

        $with = SnapshotModule::apply($this->db, $id, ['site_info' => ['wp_version' => '6.0', 'php_version' => '7.4']]);
        $this->assertContains('wp_internal', array_column($with['modules'], 'id'));
        $module = array_values(array_filter($with['modules'], fn($m) => $m['id'] === 'wp_internal'))[0];
        $this->assertSame('es', Translator::getLang(), 'la petición sigue en su idioma');
        $names = array_map(function (string $lang) {
            Translator::setLang($lang);
            return Translator::t('modules.wp_internal.name');
        }, ['es', 'en']);
        Translator::setLang('es');
        $this->assertNotSame($names[0], $names[1]);
        $this->assertSame($names[1], $module['name'], 'y el módulo, en el del informe');

        $without = SnapshotModule::apply($this->db, $id, null);
        $this->assertSame(array_column($before['modules'], 'id'), array_column($without['modules'], 'id'));
        $this->assertSame((int) $without['globalScore'], (int) $this->db->scalar('SELECT global_score FROM audits WHERE id = ?', [$id]));
        $this->assertNull(SnapshotModule::apply($this->db, 'no-existe', null));
    }

    // ─── Fechas, textos y límites que en MySQL fallaban ─────────────────

    #[Test]
    public function a_finished_task_is_saved_in_both_databases(): void
    {
        $id = $this->saveAudit(['security' => ['ssl' => 20]]);
        $now = date('Y-m-d H:i:s');
        $this->db->upsert('checklist_items', ['audit_id' => $id, 'metric_id' => 'ssl', 'completed' => 1, 'completed_at' => $now], ['audit_id', 'metric_id'], ['completed', 'completed_at']);
        $this->assertSame($now, substr((string) $this->db->scalar('SELECT completed_at FROM checklist_items WHERE audit_id = ?', [$id]), 0, 19));
        foreach (glob(dirname(__DIR__, 2) . '/api/{,*/}*.php', GLOB_BRACE) ?: [] as $file) {
            // Una fecha ISO con zona horaria la rechaza MySQL: solo vale fuera de la base.
            $this->assertDoesNotMatchRegularExpression('/(?:execute|upsert)\([^;]*date\(\'c\'\)/s', (string) file_get_contents($file), basename($file));
        }
    }

    #[Test]
    public function iso_dates_are_translated_when_moving_from_sqlite_to_mysql(): void
    {
        $m = new ReflectionMethod(CrossDbMigrator::class, 'portable');
        $this->assertSame('2026-04-20 17:00:00', $m->invoke(null, 'completed_at', '2026-04-20T19:00:00+02:00'));
        $this->assertSame('2026-04-20 17:00:00', $m->invoke(null, 'completed_at', '2026-04-20 17:00:00'));
        $this->assertSame('2026-04-20T19:00:00+02:00', $m->invoke(null, 'notes', '2026-04-20T19:00:00+02:00'));
        $this->assertNull($m->invoke(null, 'completed_at', null));
    }

    #[Test]
    public function a_wrongly_encoded_byte_does_not_lose_the_report(): void
    {
        $decoded = JsonStore::decode(JsonStore::encode(['name' => "Tem\xE9", 'score' => 80]));
        $this->assertSame(80, $decoded['score']);
        $this->assertSame("Tem\u{FFFD}", $decoded['name']);
        try {
            JsonStore::encode(['x' => INF]);
            $this->fail('lo que no se puede guardar tiene que avisar');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('JsonStore', $e->getMessage());
        }

        $key = SiteAudit::key('https://cliente.test/caf%E9/');
        $this->assertSame('cliente.test/caf%E9', $key);
        $this->assertNotFalse(json_encode([$key]));
        $this->assertSame('cliente.test/café', SiteAudit::key('https://www.cliente.test/caf%C3%A9'));
    }

    #[Test]
    public function a_failed_audit_is_remembered_in_its_own_language(): void
    {
        $url = 'https://caido.test';
        foreach (['es', 'en'] as $lang) {
            $id = AuditOrchestrator::generateUuid();
            QueueManager::enqueue($id, $url, ['lang' => $lang], '203.0.113.9');
            QueueManager::markFailed($id, "Fallo en $lang");
        }
        $this->assertStringContainsString('Fallo en es', (string) QueueManager::findRecentFailure($url, 'es'));
        $this->assertStringContainsString('Fallo en en', (string) QueueManager::findRecentFailure($url, 'en'));
        $this->assertNull(QueueManager::findRecentFailure($url, 'fr'));
        $at = (string) $this->db->scalar('SELECT completed_at FROM audit_jobs WHERE url = ? LIMIT 1', [$url]);
        $this->assertLessThan(5, abs(time() - (int) strtotime($at . ' UTC')), 'con la hora de PHP');
    }

    #[Test]
    public function very_long_addresses_are_rejected_before_reaching_the_database(): void
    {
        $this->assertSame('https://93.184.216.34/' . str_repeat('a', 100), UrlValidator::validate('https://93.184.216.34/' . str_repeat('a', 100)));
        $this->expectException(InvalidArgumentException::class);
        UrlValidator::validate('https://93.184.216.34/' . str_repeat('a', 2100));
    }

    // ─── Plugin para los clientes ───────────────────────────────────────

    private function pluginRelease(string $version, string $published): void
    {
        $zipFile = tempnam(sys_get_temp_dir(), 'pv');
        $zip = new ZipArchive();
        $zip->open($zipFile, ZipArchive::OVERWRITE);
        $zip->addFromString('mrabro-wp-snapshot-abc/wp-snapshot.php', "<?php // $version\n" . bin2hex(random_bytes(2000)));
        $zip->close();
        $this->web['https://api.github.com/repos/mrabro/wp-snapshot/releases/latest'] = [200, (string) json_encode([
            'tag_name' => $version, 'name' => $version, 'published_at' => $published, 'assets' => [], 'zipball_url' => "https://api.github.com/zip/$version",
        ])];
        $this->web["https://api.github.com/zip/$version"] = [200, (string) file_get_contents($zipFile)];
        unlink($zipFile);
        Fetcher::endScan(); // cada consulta es nueva, como fuera de un análisis
    }

    #[Test]
    public function a_new_plugin_version_waits_for_the_admin(): void
    {
        $dir = dirname(__DIR__, 2) . '/storage/plugins/wp-snapshot';
        if (is_dir($dir) && glob("$dir/*")) $this->markTestSkipped('Ya hay una copia del plugin en esta carpeta de trabajo.');
        try {
            $this->pluginRelease('v1.0', '2026-01-01T00:00:00Z');
            $this->assertSame('v1.0', PluginVault::check('wp-snapshot')['version'] ?? null, 'la primera copia se descarga sola');
            $this->assertNull(PluginVault::check('wp-snapshot')['available']);

            $this->pluginRelease('v1.1', '2026-02-01T00:00:00Z');
            $status = PluginVault::check('wp-snapshot');
            $this->assertSame(['v1.0', 'v1.1'], [$status['version'], $status['available']['version']]);
            $served = hash_file('sha256', (string) PluginVault::getZipPath('wp-snapshot'));
            $this->assertSame($status['sha256'], $served, 'los clientes siguen con la aprobada');

            // Sale otra mientras el admin mira la 1.1: no se publica sin que la vea.
            $this->pluginRelease('v1.2', '2026-03-01T00:00:00Z');
            $status = PluginVault::refresh('wp-snapshot', true, '2026-02-01T00:00:00Z');
            $this->assertSame(['v1.0', 'v1.2'], [$status['version'], $status['available']['version']]);
            $status = PluginVault::refresh('wp-snapshot', true, '2026-03-01T00:00:00Z');
            $this->assertSame(['v1.2', null], [$status['version'], $status['available']]);
        } finally {
            BackupFixtures::removeDir($dir);
        }
    }

    // ─── Entradas ───────────────────────────────────────────────────────

    #[Test]
    public function project_colour_is_only_hexadecimal(): void
    {
        foreach (['#fff', '#0D9488', '#0d9488cc'] as $ok) $this->assertSame($ok, Project::color($ok));
        foreach (['red', '#12', '#fffff', 'url(https://x.test)', '#fff;background:url(x)', "#fff\n", ['#fff'], null, 5] as $bad) {
            $this->assertContains(Project::color($bad), [null, '#fff'], json_encode($bad));
        }
        $this->assertNull(Project::color('#fff url(/api/admin/logout.php)'));
    }

    #[Test]
    public function an_empty_or_broken_contact_does_not_open_the_report(): void
    {
        foreach (['lead_gate_require_email', 'lead_gate_require_name', 'lead_gate_require_whatsapp'] as $k) $this->db->setting($k, '0');
        $missing = fn(array $d) => LeadCapture::missing(LeadCapture::clean($d));
        $this->assertSame('api.lead.contact_required', $missing([]));
        $this->assertSame('api.lead.whatsapp_invalid', $missing(['leadWhatsapp' => 'hola']));
        $this->assertSame('api.lead.email_invalid', $missing(['leadEmail' => 'x']));
        $this->assertNull($missing(['leadWhatsapp' => '+57 300 123 4567']));
    }

    // ─── Fallos de la base ──────────────────────────────────────────────

    #[Test]
    public function counting_errors_are_not_taken_for_zero(): void
    {
        $user = $this->client('cuota@cliente.test');
        $this->db->execute('ALTER TABLE audit_jobs RENAME TO audit_jobs_x');
        try {
            UserAuth::pendingAuditCount($user);
            $this->fail('un fallo no puede contar como «no ha usado ninguna»');
        } catch (PDOException $e) {
            $this->assertNotSame('', $e->getMessage());
        } finally {
            $this->db->execute('ALTER TABLE audit_jobs_x RENAME TO audit_jobs');
        }
    }
}
