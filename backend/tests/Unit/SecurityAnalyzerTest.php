<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Módulo de seguridad: un caso por cada falso positivo o negativo corregido. */
final class SecurityAnalyzerTest extends ScanTestCase
{
    private const HOME = 'https://sitio.com/';
    private const WP_HTML = '<html lang="es"><head><title>Sitio</title><link rel="stylesheet" href="https://sitio.com/wp-content/themes/astra/style.css"></head><body>hola</body></html>';

    private string $dbPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dbPath = sys_get_temp_dir() . '/imagina_sec_test_' . uniqid() . '.db';
        putenv('DB_DRIVER=sqlite');
        putenv('DB_SQLITE_PATH=' . $this->dbPath);
        Database::reset();
        Database::getInstance()->initSchema();

        $this->serve('http://sitio.com/', ['statusCode' => 200, 'finalUrl' => self::HOME]);
        $this->serve('SSL ssl://sitio.com:443', self::cert('-10 days', '+80 days'));
        $this->serve('TLS tls1.0://sitio.com:443', ['accepted' => false]);
        $this->serve('TLS tls1.1://sitio.com:443', ['accepted' => false]);
        $this->serveDns('sitio.com', 'MX', ['10 mail.sitio.com.']);
        $this->serveDns('sitio.com', 'TXT', ['v=spf1 include:_spf.google.com ~all']);
        $this->serveDns('_dmarc.sitio.com', 'TXT', ['v=DMARC1; p=reject; rua=mailto:a@sitio.com']);
        $this->serveDns('sitio.com', 'DS', []);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        Database::reset();
        foreach (['', '-wal', '-shm'] as $suffix) @unlink($this->dbPath . $suffix);
        putenv('DB_SQLITE_PATH');
    }

    private static function cert(string $from, string $to): array
    {
        return [
            'found' => true, 'issuer' => "Let's Encrypt", 'protocol' => 'TLSv1.3',
            'validFrom' => date('Y-m-d', strtotime($from)), 'validTo' => date('Y-m-d', strtotime($to)),
            'daysUntilExpiry' => max(0, (int) floor((strtotime($to) - time()) / 86400)),
        ];
    }

    private function analyze(array $wpData = [], array $headers = [], string $html = self::WP_HTML, string $url = self::HOME): array
    {
        return (new SecurityAnalyzer($url, $html, $headers, $wpData + ['isWordPress' => true]))->analyze();
    }

    private static function plugin(string $slug, ?string $version, ?string $latest = null): array
    {
        return ['slug' => $slug, 'name' => ucfirst($slug), 'detectedVersion' => $version, 'latestVersion' => $latest];
    }

    // ─── Certificado y transporte ───────────────────────────────────────

    public static function certificateErrors(): array
    {
        return [
            ['SSL certificate problem: certificate has expired', 0, 'vencido'],
            ['SSL certificate problem: self-signed certificate', 0, 'autofirmado'],
            ["SSL: no alternative certificate subject name matches target host name 'sitio.com'", 0, 'otro dominio'],
            ['SSL certificate problem: unable to get local issuer certificate', 55, 'incompleta'],
        ];
    }

    #[Test]
    #[DataProvider('certificateErrors')]
    public function an_invalid_certificate_says_the_real_reason(string $error, int $score, string $word): void
    {
        Fetcher::allowInvalidCertificate('sitio.com', $error);
        $ssl = $this->metric($this->analyze(), 'ssl_valid');
        $this->assertSame($score, $ssl['score']);
        $this->assertStringContainsStringIgnoringCase($word, $ssl['displayValue'] . ' ' . $ssl['description']);
    }

    #[Test]
    public function a_certificate_close_to_its_automatic_renewal_is_not_a_problem(): void
    {
        $this->serve('SSL ssl://sitio.com:443', self::cert('-65 days', '+25 days'));
        $this->assertSame(100, $this->metric($this->analyze(), 'ssl_valid')['score']);

        $this->serve('SSL ssl://sitio.com:443', self::cert('-87 days', '+3 days'));
        $this->assertSame(65, $this->metric($this->analyze(), 'ssl_valid')['score']);
    }

    #[Test]
    public function a_site_without_https_is_one_critical_problem_and_not_two(): void
    {
        $this->serve(self::HOME, ['statusCode' => 0, 'error' => 7]);
        $module = $this->analyze([], [], self::WP_HTML, 'http://sitio.com/');
        $this->assertSame(0, $this->metric($module, 'ssl_valid')['score']);
        $this->assertNull($this->findMetric($module, 'https_redirect'));
    }

    #[Test]
    public function http_without_redirect_is_reported(): void
    {
        $this->serve('http://sitio.com/', self::WP_HTML);
        $this->assertSame(40, $this->metric($this->analyze(), 'https_redirect')['score']);
    }

    #[Test]
    public function old_tls_is_only_affirmed_when_it_could_be_tested(): void
    {
        $this->serve('TLS tls1.0://sitio.com:443', ['accepted' => null]);
        $this->assertNull($this->metric($this->analyze(), 'weak_tls')['score']);

        $this->serve('TLS tls1.1://sitio.com:443', ['accepted' => true]);
        $tls = $this->metric($this->analyze(), 'weak_tls');
        $this->assertSame([65, ['TLS 1.1']], [$tls['score'], $tls['details']['weakVersions']]);
    }

    #[Test]
    public function a_published_repository_needs_real_content(): void
    {
        $this->serve('https://sitio.com/.git/HEAD', '<!doctype html><title>Inicio</title>');
        $this->assertSame(100, $this->metric($this->analyze(), 'source_code_exposure')['score']);

        $this->serve('https://sitio.com/.git/HEAD', "ref: refs/heads/main\n");
        $this->assertSame(0, $this->metric($this->analyze(), 'source_code_exposure')['score']);
    }

    // ─── Cabeceras ──────────────────────────────────────────────────────

    #[Test]
    public function frame_ancestors_replaces_x_frame_options_and_preload_is_not_required(): void
    {
        $metric = $this->metric($this->analyze([], [
            'content-security-policy' => "frame-ancestors 'self'",
            'strict-transport-security' => 'max-age=31536000',
            'x-content-type-options' => 'nosniff',
            'referrer-policy' => 'no-referrer',
            'permissions-policy' => 'camera=()',
        ]), 'security_headers');
        $this->assertSame([100, []], [$metric['score'], $metric['details']['missing']]);
    }

    #[Test]
    public function missing_headers_are_an_improvement_and_never_critical(): void
    {
        $this->assertSame(50, $this->metric($this->analyze(), 'security_headers')['score']);
    }

    #[Test]
    public function only_software_versions_count_as_exposed(): void
    {
        $this->assertSame(100, $this->metric($this->analyze([], ['server' => 'nginx', 'x-powered-by' => 'Next.js']), 'exposed_headers')['score']);
        $metric = $this->metric($this->analyze([], ['server' => 'Apache/2.4.41 (Ubuntu)']), 'exposed_headers');
        $this->assertSame([78, ['Server: Apache/2.4.41 (Ubuntu)']], [$metric['score'], $metric['details']['exposed']]);
    }

    #[Test]
    public function integrity_is_only_suggested_where_it_is_possible(): void
    {
        $google = '<script src="https://www.googletagmanager.com/gtag/js?id=G-1"></script>';
        $this->assertNull($this->findMetric($this->analyze([], [], self::WP_HTML . $google), 'sri'));

        $metric = $this->metric($this->analyze([], [], self::WP_HTML . '<script src="https://cdn.jsdelivr.net/npm/swiper@11.0.5/swiper.min.js"></script>'), 'sri');
        $this->assertNull($metric['score']);
        $this->assertNotSame('', $metric['recommendation']);
    }

    // ─── Correo ─────────────────────────────────────────────────────────

    #[Test]
    public function a_domain_without_mail_is_not_penalized_for_spf_or_dmarc(): void
    {
        $this->serveDns('sitio.com', 'MX', []);
        $this->serveDns('sitio.com', 'TXT', []);
        $this->serveDns('_dmarc.sitio.com', 'TXT', []);
        $module = $this->analyze();
        $this->assertNull($this->metric($module, 'spf')['score']);
        $this->assertNull($this->metric($module, 'dmarc')['score']);
    }

    #[Test]
    public function a_dns_failure_is_not_a_missing_record(): void
    {
        $this->serveDns('sitio.com', 'TXT', null);
        $this->serveDns('_dmarc.sitio.com', 'TXT', null);
        $module = $this->analyze();
        $this->assertNull($this->metric($module, 'spf')['score']);
        $this->assertNull($this->metric($module, 'dmarc')['score']);
    }

    #[Test]
    public function two_dmarc_records_cancel_each_other(): void
    {
        $this->serveDns('_dmarc.sitio.com', 'TXT', ['v=DMARC1; p=reject', 'v=DMARC1; p=none']);
        $this->assertSame(55, $this->metric($this->analyze(), 'dmarc')['score']);
    }

    #[Test]
    public function mail_is_checked_on_the_registrable_domain_and_never_on_a_borrowed_one(): void
    {
        $this->serveDns('sitio.com.co', 'MX', ['10 mx.sitio.com.co.']);
        $this->serveDns('sitio.com.co', 'TXT', ['v=spf1 -all']);
        $this->serveDns('_dmarc.sitio.com.co', 'TXT', ['v=DMARC1; p=quarantine']);
        $module = $this->analyze([], [], self::WP_HTML, 'https://www.sitio.com.co/');
        $this->assertSame([100, 'sitio.com.co'], [$this->metric($module, 'spf')['score'], $this->metric($module, 'spf')['details']['domain']]);

        $module = $this->analyze([], [], self::WP_HTML, 'https://cliente.vercel.app/');
        $this->assertNull($this->findMetric($module, 'spf'));
        $this->assertNull($this->findMetric($module, 'dnssec'));
    }

    // ─── Código inyectado ───────────────────────────────────────────────

    #[Test]
    public function hidden_spam_links_and_known_campaigns_are_detected(): void
    {
        $spam = '<div style="position:absolute;left:-9999px">';
        foreach (['a', 'b', 'c'] as $x) $spam .= "<a href=\"https://$x-farmacia.ru/\">buy viagra $x</a>";
        $this->assertSame(0, $this->metric($this->analyze([], [], self::WP_HTML . $spam . '</div>'), 'malware_signs')['score']);

        $script = '<script src="https://js.statisticscripts.com/k.js"></script>';
        $this->assertSame(0, $this->metric($this->analyze([], [], self::WP_HTML . $script), 'malware_signs')['score']);
    }

    public static function healthyPages(): array
    {
        $links = '<a href="https://a.com/">casino</a><a href="https://b.com/">viagra</a><a href="https://c.com/">poker online</a>';
        return [
            'enlaces visibles' => ["<title>Noticias</title><p>$links</p>"],
            'farmacia con menú oculto' => ["<title>Farmacia: viagra y más</title><nav style=\"display:none\">$links</nav>"],
            'píxel oculto' => ['<title>Sitio</title><noscript><iframe style="display:none;visibility:hidden" src="https://www.googletagmanager.com/ns.html"></iframe></noscript>'],
            'emoji de WordPress' => ['<title>Sitio</title><script>var e=String.fromCharCode(55356,56826,55356,56819)</script>'],
            'sitio con versión en japonés' => ['<html lang="es"><link rel="alternate" hreflang="ja" href="/ja"><title>ニュースサイトです</title>'],
        ];
    }

    #[Test]
    #[DataProvider('healthyPages')]
    public function healthy_pages_are_never_accused_of_malware(string $html): void
    {
        $this->assertSame(100, $this->metric($this->analyze([], [], $html), 'malware_signs')['score']);
    }

    // ─── Archivos y carpetas de WordPress ───────────────────────────────

    #[Test]
    public function an_installed_wordpress_is_not_an_open_installer(): void
    {
        $this->serve('https://sitio.com/wp-admin/install.php', '<h1>Ya está instalado</h1><p>Parece que ya has instalado WordPress.</p>');
        $this->assertSame(100, $this->metric($this->analyze(), 'wp_install_files')['score']);

        $this->serve('https://sitio.com/wp-admin/install.php', '<form id="setup" method="post"><input name="weblog_title"></form>');
        $this->assertSame(0, $this->metric($this->analyze(), 'wp_install_files')['score']);
    }

    #[Test]
    public function a_listing_needs_the_server_index_page(): void
    {
        $this->serve('https://sitio.com/wp-content/uploads/', '<title>Sitio</title><p>Index of our work</p>');
        $this->assertSame(100, $this->metric($this->analyze(), 'directory_listing')['score']);

        $this->serve('https://sitio.com/wp-content/uploads/', '<title>Index of /wp-content/uploads</title>');
        $metric = $this->metric($this->analyze(), 'directory_listing');
        $this->assertSame([65, ['/wp-content/uploads/']], [$metric['score'], $metric['details']['exposed']]);
    }

    #[Test]
    public function the_readme_and_the_security_plugin_only_inform(): void
    {
        $this->assertNull($this->findMetric($this->analyze(), 'wp_info_files'));
        $this->serve('https://sitio.com/readme.html', '<title>WordPress › ReadMe</title>');
        $module = $this->analyze();
        $this->assertNull($this->metric($module, 'wp_info_files')['score']);
        $this->assertNull($this->metric($module, 'security_plugin')['score']);
    }

    // ─── CVE ────────────────────────────────────────────────────────────

    #[Test]
    public function core_vulnerabilities_are_counted_once_per_cve(): void
    {
        $this->serveJson(WpCoreVersion::spec()['url'], ['offers' => [['version' => '7.2']]]);
        $this->serve(VulnerabilityFeed::spec('core', '6.7.2')['url'], $this->fixture('wpvulnerability-core-6.7.2.json'));
        $metric = $this->metric($this->analyze(['wpVersion' => '6.7.2']), 'core_vulnerabilities');
        $this->assertLessThan(50, $metric['score']);
        $this->assertSame(4, $metric['value'], '14 entradas de varias fuentes, 4 CVE distintos');
        $this->assertStringStartsWith('CVE-', $metric['details']['vulnerabilities'][0]['cve']);
    }

    #[Test]
    public function a_plugin_with_a_confirmed_cve_is_critical_and_a_patched_one_is_clean(): void
    {
        $this->serve(VulnerabilityFeed::spec('plugin', 'jetpack')['url'], $this->fixture('wpvulnerability-plugin-jetpack.json'));
        $old = $this->metric($this->analyze(['plugins' => [self::plugin('jetpack', '12.0', '16.4')]]), 'plugin_vulnerabilities');
        $this->assertLessThan(50, $old['score']);
        $cves = array_column($old['details']['vulnerabilities'], 'cve');
        $this->assertContains('CVE-2023-2996', $cves);
        $this->assertNotContains('', $cves, 'el mismo fallo sin CVE no se repite');
        // "= 11.4" y "<= 9.1 sin corregir" no afectan a la 12.0.
        $this->assertNotContains('CVE-2023-54332', $cves);
        $this->assertNotContains('CVE-2022-50958', $cves);

        $this->assertSame(100, $this->metric($this->analyze(['plugins' => [self::plugin('jetpack', '16.4')]]), 'plugin_vulnerabilities')['score']);
    }

    #[Test]
    public function a_plugin_without_a_known_version_is_listed_apart(): void
    {
        $this->serve(VulnerabilityFeed::spec('plugin', 'jetpack')['url'], $this->fixture('wpvulnerability-plugin-jetpack.json'));
        $metric = $this->metric($this->analyze(['plugins' => [self::plugin('jetpack', null)]]), 'plugin_vulnerabilities');
        $this->assertNull($metric['score']);
        $this->assertSame(['Jetpack'], $metric['details']['unverified']);
        $this->assertSame([], $metric['details']['vulnerabilities']);
    }

    #[Test]
    public function a_service_failure_is_not_a_clean_result(): void
    {
        $this->serve('~wpvulnerability\.net~', '', 503);
        $module = $this->analyze(['plugins' => [self::plugin('jetpack', '12.0')], 'wpVersion' => '6.7.2', 'theme' => ['slug' => 'astra', 'name' => 'Astra', 'version' => '4.0']]);
        foreach (['core', 'plugin', 'theme'] as $type) $this->assertNull($this->metric($module, "{$type}_vulnerabilities")['score'], $type);
    }

    #[Test]
    public function the_example_row_of_old_versions_never_accuses_elementor(): void
    {
        $insert = 'INSERT INTO vulnerabilities (plugin_slug, plugin_name, affected_versions, severity, cve_id, description, fixed_in_version) VALUES (?, ?, ?, ?, ?, ?, ?)';
        $db = Database::getInstance();
        $db->execute($insert, ['elementor', 'Elementor', '<3.18.0', 'high', 'CVE-2024-0001', 'Ejemplo', '3.18.0']);
        $db->execute($insert, ['formulario', 'Formulario', '<= 2.0', 'high', 'CVE-2025-1111', 'Fallo', '2.0']);
        $module = $this->analyze(['plugins' => [self::plugin('elementor', '3.10.0'), self::plugin('formulario', '2.0')]]);
        $this->assertSame(100, $this->metric($module, 'plugin_vulnerabilities')['score']);

        // Una fila cargada por el admin sí cuenta.
        $db->execute($insert, ['formulario', 'Formulario', '<2.5', 'high', 'CVE-2025-2222', 'Otro fallo', '2.5']);
        $module = $this->analyze(['plugins' => [self::plugin('formulario', '2.0')]]);
        $this->assertSame(20, $this->metric($module, 'plugin_vulnerabilities')['score']);
    }

    #[Test]
    public function the_parent_theme_is_checked_too(): void
    {
        $this->serveJson(VulnerabilityFeed::spec('theme', 'padre')['url'], ['error' => 0, 'data' => ['vulnerability' => [[
            'name' => 'Padre < 3.0', 'operator' => ['max_version' => '3.0', 'max_operator' => 'lt', 'unfixed' => '0'],
            'source' => [['id' => 'CVE-2025-3333', 'description' => 'XSS']], 'impact' => ['cvss3' => ['score' => '8.8', 'severity' => 'high']],
        ]]]]);
        $theme = ['slug' => 'hijo', 'name' => 'Hijo', 'version' => '1.0', 'parent' => ['slug' => 'padre', 'name' => 'Padre', 'version' => '2.0']];
        $this->assertSame(20, $this->metric($this->analyze(['theme' => $theme]), 'theme_vulnerabilities')['score']);
    }
}
