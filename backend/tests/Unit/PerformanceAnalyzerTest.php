<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\Test;

/** Módulo de rendimiento. */
final class PerformanceAnalyzerTest extends ScanTestCase
{
    private const URL = 'https://sitio.com/';

    private function analyze(array $headers = [], float $ttfb = 200, string $html = '<html></html>'): PerformanceAnalyzer
    {
        return new PerformanceAnalyzer(self::URL, $html, $headers, $ttfb);
    }

    private function servePsi(?callable $change = null): void
    {
        $data = json_decode($this->fixture('psi-lighthouse-13.json'), true);
        if ($change !== null) $change($data);
        $this->serveJson('~^https://www\.googleapis\.com/pagespeedonline/~', $data);
    }

    #[Test]
    public function without_pagespeed_there_is_no_number(): void
    {
        $this->serve('~^https://www\.googleapis\.com/pagespeedonline/~', '{"error":{"code":429}}', 429);
        $analyzer = $this->analyze();
        $module = $analyzer->analyze();
        $this->assertNull($module['score']);
        foreach (['pagespeed_mobile', 'pagespeed_desktop', 'core_web_vitals_field'] as $id) {
            $this->assertNull($this->metric($module, $id)['score'], $id);
        }
        foreach (['lcp', 'fcp', 'cls', 'tbt', 'pagespeed_opportunities'] as $id) {
            $this->assertNull($this->findMetric($module, $id), "$id no se inventa");
        }
        $this->assertNull($analyzer->getMobileScore());
    }

    #[Test]
    public function lab_details_are_not_counted_twice(): void
    {
        $this->servePsi();
        $analyzer = $this->analyze();
        $module = $analyzer->analyze();
        $this->assertIsInt($module['score']);
        foreach (['fcp', 'cls', 'tbt', 'pagespeed_opportunities'] as $id) {
            $metric = $this->metric($module, $id);
            $this->assertNull($metric['score'], $id);
            $this->assertNotNull($metric['value'], $id);
        }
        // De esta sale el impacto económico, por eso conserva nota (pesa 0).
        $this->assertNotNull($this->metric($module, 'lcp')['score']);
        $this->assertSame(1222.0, $analyzer->getExtendedData()['observed']['lcp']);
        $this->assertNotEmpty($analyzer->getNetworkRequests());
    }

    #[Test]
    public function real_visitor_data_is_scored_including_inp(): void
    {
        $this->servePsi();
        $metric = $this->metric($this->analyze()->analyze(), 'core_web_vitals_field');
        $this->assertSame(40, $metric['score'], 'INP de 620 ms es deficiente');
        $this->assertSame(['lcp' => 'improve', 'inp' => 'poor', 'cls' => 'good'], $metric['details']['ratings']);
        $this->assertSame(0.05, $metric['details']['values']['cls']);

        $this->servePsi(function (array &$data) { unset($data['loadingExperience']); });
        $this->assertNull($this->metric($this->analyze()->analyze(), 'core_web_vitals_field')['score'], 'sin tráfico no hay nota');
    }

    #[Test]
    public function the_audit_language_reaches_pagespeed(): void
    {
        Translator::setLang('en');
        $this->servePsi();
        $this->analyze()->analyze();
        $this->assertStringContainsString('locale=en', $this->requests[0]);
    }

    #[Test]
    public function headers_that_forbid_caching_are_not_a_cache(): void
    {
        $headers = ['cache-control' => 'no-store, no-cache, must-revalidate, max-age=0', 'expires' => 'Thu, 19 Nov 1981 08:52:00 GMT', 'etag' => '"x"'];
        $this->assertSame(65, $this->metric($this->analyze($headers, 1500)->analyze(), 'cache_headers')['score']);
        // Responde rápido: puede tener una cache que no se ve.
        $this->assertNull($this->metric($this->analyze($headers, 150)->analyze(), 'cache_headers')['score']);
        $this->assertSame(100, $this->metric($this->analyze($headers + ['x-litespeed-cache' => 'hit'], 1500)->analyze(), 'cache_headers')['score']);
        $this->assertSame(100, $this->metric($this->analyze([], 1500, '<!-- This website is like a Rocket, isn\'t it? -->')->analyze(), 'cache_headers')['score']);
    }

    #[Test]
    public function server_time_uses_the_limits_of_google(): void
    {
        $this->assertSame(100, $this->metric($this->analyze([], 790)->analyze(), 'ttfb')['score']);
        $this->assertSame(65, $this->metric($this->analyze([], 1200)->analyze(), 'ttfb')['score']);
        $this->assertSame(30, $this->metric($this->analyze([], 4000)->analyze(), 'ttfb')['score']);
    }

    #[Test]
    public function compression_only_matters_when_there_is_something_to_compress(): void
    {
        $this->assertNull($this->findMetric($this->analyze()->analyze(), 'compression'));
        $this->assertSame(55, $this->metric($this->analyze([], 200, str_repeat('a', 5000))->analyze(), 'compression')['score']);
        $this->assertSame(100, $this->metric($this->analyze(['content-encoding' => 'br'], 200, str_repeat('a', 5000))->analyze(), 'compression')['score']);
    }
}
