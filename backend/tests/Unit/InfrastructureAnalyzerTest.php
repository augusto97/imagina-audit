<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Infraestructura, dominio, hosting y stack tecnológico. */
final class InfrastructureAnalyzerTest extends ScanTestCase
{
    private function analyze(array $headers = [], string $http = '2', string $url = 'https://sitio.com/'): array
    {
        return (new InfrastructureAnalyzer($url, $headers, $http))->analyze();
    }

    private function serveDomain(string $domain, string $expires, array $status = ['active']): void
    {
        $this->serveJson("https://rdap.org/domain/$domain", [
            'status' => $status,
            'entities' => [['roles' => ['registrar'], 'vcardArray' => ['vcard', [['version', [], 'text', '4.0'], ['fn', [], 'text', 'Registrador S.A.']]]]],
            'events' => [['eventAction' => 'registration', 'eventDate' => '2010-01-01T00:00:00Z'], ['eventAction' => 'expiration', 'eventDate' => date('c', strtotime($expires))]],
        ]);
    }

    public static function expirations(): array
    {
        return [['+200 days', 100], ['+20 days', 70], ['+5 days', 55], ['-3 days', 20]];
    }

    #[Test]
    #[DataProvider('expirations')]
    public function domain_expiry_is_scored(string $expires, int $score): void
    {
        $this->serveDomain('sitio.com', $expires);
        $metric = $this->metric($this->analyze(), 'domain_expiry');
        $this->assertSame([$score, 'Registrador S.A.'], [$metric['score'], $metric['details']['registrar']]);
    }

    #[Test]
    public function the_domain_of_the_client_is_consulted(): void
    {
        $this->serveDomain('sitio.org.co', '-2 days', ['redemption period']);
        $this->assertSame(5, $this->metric($this->analyze([], '2', 'https://www.sitio.org.co/'), 'domain_expiry')['score']);
        // Sin datos no se inventa, y un subdominio prestado no es suyo.
        $this->assertNull($this->metric($this->analyze(), 'domain_expiry')['score']);
        $this->assertNull($this->findMetric($this->analyze([], '2', 'https://cliente.netlify.app/'), 'domain_expiry'));
    }

    #[Test]
    public function only_an_exposed_and_abandoned_php_is_reported(): void
    {
        $this->assertNull($this->findMetric($this->analyze(['x-powered-by' => 'Next.js']), 'php_eol'));
        $this->assertSame(40, $this->metric($this->analyze(['x-powered-by' => 'PHP/7.4.33']), 'php_eol')['score']);
        $this->assertSame(60, $this->metric($this->analyze(['x-powered-by' => 'PHP/8.0.30']), 'php_eol')['score']);
        $this->assertNull($this->metric($this->analyze(['x-powered-by' => 'PHP/8.1.2-1ubuntu2.19']), 'php_eol')['score']);
        $this->assertSame(100, $this->metric($this->analyze(['x-powered-by' => 'PHP/8.4.2']), 'php_eol')['score']);
    }

    #[Test]
    public function php_support_follows_the_calendar(): void
    {
        $this->assertSame('supported', PhpSupport::status('8.2.10', strtotime('2026-12-30 UTC'))['state']);
        $this->assertSame('ended', PhpSupport::status('8.2.10', strtotime('2027-01-02 UTC'))['state']);
        $this->assertSame('unknown', PhpSupport::status('9.0.0')['state']);
    }

    public static function cdns(): array
    {
        return [
            [['x-vercel-id' => 'iad1::x'], 'Vercel'], [['server' => 'hcdn'], 'Hostinger CDN'], [['server' => 'BunnyCDN-MI1-1'], 'Bunny CDN'],
            [['x-sucuri-id' => '15'], 'Sucuri'], [['x-served-by' => 'cache-bog-1'], 'Fastly'], [['cf-ray' => '1-BOG'], 'Cloudflare'],
            [['x-served-by' => 'sitio.com'], null], [['x-cache' => 'HIT', 'via' => '1.1 varnish'], null],
        ];
    }

    #[Test]
    #[DataProvider('cdns')]
    public function cdns_are_recognized_and_a_missing_one_only_suggests(array $headers, ?string $name): void
    {
        $metric = $this->metric($this->analyze($headers), 'cdn');
        $this->assertNull($metric['score']);
        $this->assertSame($name !== null, $metric['value']);
        if ($name !== null) $this->assertSame($name, $metric['displayValue']);
    }

    #[Test]
    public function an_unknown_protocol_is_not_penalized(): void
    {
        $this->assertNull($this->metric($this->analyze([], ''), 'http_protocol')['score']);
        $this->assertSame(65, $this->metric($this->analyze([], '1.1'), 'http_protocol')['score']);
        $this->assertSame(100, $this->metric($this->analyze([], '3'), 'http_protocol')['score']);
    }

    // ─── Stack tecnológico ──────────────────────────────────────────────

    #[Test]
    public function ordinary_words_are_not_technologies(): void
    {
        $html = '<html><body><p>Reacciones a la vuelta rectangular en la zona alpina. Our foundation. oxy-gen ct-section</p>'
            . '<script src="/cdn-cgi/scripts/7d0fa10a/cloudflare-static/rocket-loader.min.js"></script></body></html>';
        $stack = (new TechDetector($html, [], 'https://sitio.com/'))->detect();
        foreach (['jsLibraries', 'cssFramework', 'pageBuilder', 'cachePlugin', 'ecommerce', 'analytics'] as $key) $this->assertSame([], $stack[$key], $key);
        $this->assertNull($stack['cms']);
    }

    #[Test]
    public function real_technologies_are_recognized(): void
    {
        $this->serveJson('http://ip-api.com/json/203.0.113.10?fields=status,country,city,isp,org,reverse', ['status' => 'success', 'country' => 'Colombia', 'city' => 'Bogotá', 'isp' => 'Hostinger International', 'org' => '', 'reverse' => '']);
        $this->serveDns('sitio.com', 'NS', ['ns1.dns-parking.com.']);
        $html = '<html><head><meta name="generator" content="WordPress 7.2"><link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400&amp;family=Inter" rel="stylesheet">'
            . '<script src="/wp-includes/js/jquery/jquery.min.js?ver=3.7.1"></script><script src="/wp-content/plugins/elementor/assets/js/frontend.min.js"></script>'
            . '<link rel="stylesheet" href="/lib/bootstrap@5.3.3/dist/css/bootstrap.min.css"></head><body><div class="wp-block-group"></div></body></html>';
        $stack = (new TechDetector($html, ['server' => 'nginx/1.2', 'x-litespeed-cache' => 'hit'], 'https://www.sitio.com/', '2'))->detect();
        $this->assertSame(['WordPress 7.2', 'Nginx', 'HTTP/2'], [$stack['cms'], $stack['server'], $stack['httpProtocol']]);
        $this->assertSame(['Elementor', 'Gutenberg (Bloques)'], $stack['pageBuilder']);
        $this->assertSame([['jQuery'], ['Bootstrap'], ['LiteSpeed Cache']], [$stack['jsLibraries'], $stack['cssFramework'], $stack['cachePlugin']]);
        $this->assertSame(['Google Fonts', 'Open Sans', 'Inter'], $stack['fonts']);
        $this->assertSame(['Hostinger', 'Colombia', ['ns1.dns-parking.com']], [$stack['hostingInfo']['provider'], $stack['hostingInfo']['country'], $stack['hostingInfo']['nameservers']]);
    }
}
