<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** El scan completo, sin red. */
final class AuditOrchestratorTest extends ScanTestCase
{
    private const PAGE = '<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Hotel Azul en Cartagena | Reservas</title>'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="generator" content="WordPress 7.2">'
        . '<link rel="https://api.w.org/" href="https://hotel.com/wp-json/"><link rel="stylesheet" href="/wp-content/themes/azul/style.css?ver=1">'
        . '<script src="/wp-content/plugins/reservas/r.js?ver=1.0"></script></head><body><h1>Hotel Azul</h1><a href="/contacto">Contacto</a><img src="/foto.jpg" alt="Vista"></body></html>';

    private function audit(string $url = 'https://hotel.com/'): array
    {
        return (new AuditOrchestrator($url))->run();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->serve('https://hotel.com/', self::PAGE, 200, ['content-type' => 'text/html; charset=utf-8', 'server' => 'nginx']);
    }

    #[Test]
    public function a_scan_produces_every_module_with_scores_and_solutions(): void
    {
        $this->serve('~runPagespeed.*strategy=mobile~', $this->fixture('psi-lighthouse-13.json'));
        $this->serve('~runPagespeed.*strategy=desktop~', $this->fixture('psi-lighthouse-13.json'));
        $audit = $this->audit();

        $this->assertSame(['wordpress', 'security', 'performance', 'seo', 'mobile', 'infrastructure', 'conversion', 'page_health'], array_column($audit['modules'], 'id'));
        foreach ($audit['modules'] as $module) {
            $this->assertNotEmpty($module['metrics'], "{$module['id']} falló");
            $this->assertStringNotContainsString('{{', $module['summary']);
        }
        $this->assertTrue($audit['isWordPress']);
        $this->assertIsInt($audit['globalScore']);
        $this->assertNotSame('unknown', $audit['globalLevel']);
        $this->assertNotEmpty($audit['solutionMap']);
        $this->assertSame(['ttfb', 'fcp', 'lcp', 'dcl', 'load'], array_keys($audit['extendedPerf']['observed']));
        $this->assertNotEmpty($audit['waterfall']);
        $this->assertNotFalse(json_encode($audit));
    }

    #[Test]
    public function no_text_is_left_untranslated_or_with_placeholders(): void
    {
        foreach (['es', 'en'] as $lang) {
            Translator::setLang($lang);
            array_walk_recursive($this->audit()['modules'], function ($value, $key) use ($lang): void {
                if (!is_string($value) || !in_array($key, ['name', 'displayValue', 'description', 'recommendation', 'imaginaSolution', 'summary'], true)) return;
                $this->assertDoesNotMatchRegularExpression('/\{\{\w+\}\}|^[a-z_]+(?:\.[a-z0-9_]+)+$/', $value, $lang);
            });
        }
    }

    #[Test]
    public function nothing_is_downloaded_twice_and_suspicious_files_go_last(): void
    {
        $this->audit();
        $gets = array_values(array_filter($this->requests, fn($r) => str_starts_with($r, 'GET ') && !str_contains($r, 'cloudflare-dns.com')));
        $repeated = array_filter(array_count_values($gets), fn($n) => $n > 1);
        // /.env se pide como archivo suelto y como código fuente, con topes distintos.
        unset($repeated['GET https://hotel.com/.env']);
        $this->assertSame([], $repeated);

        $position = fn(string $url) => array_search("GET $url", $gets, true);
        foreach (['robots.txt', 'wp-login.php', 'wp-content/plugins/reservas/readme.txt', 'foto.jpg'] as $benign) {
            $this->assertLessThan($position('https://hotel.com/wp-config.php.bak'), $position("https://hotel.com/$benign"), $benign);
        }
    }

    #[Test]
    public function without_pagespeed_there_is_no_invented_performance_score(): void
    {
        $this->serve('~runPagespeed~', '{}', 429);
        $performance = array_column($this->audit()['modules'], null, 'id')['performance'];
        $this->assertNull($performance['score']);
        $this->assertSame('unknown', $performance['level']);
    }

    #[Test]
    public function an_expired_certificate_is_the_top_problem_and_not_the_end_of_the_scan(): void
    {
        $this->serve('https://hotel.com/', ['error' => 60, 'errorMessage' => 'SSL certificate problem: certificate has expired', 'body' => self::PAGE, 'headers' => ['content-type' => 'text/html']]);
        $audit = $this->audit();
        $security = array_column($audit['modules'], null, 'id')['security'];
        $ssl = $this->metric($security, 'ssl_valid');
        $this->assertSame('critical', $ssl['level']);
        $this->assertStringStartsWith($ssl['name'], $audit['solutionMap'][0]['problem']);
        // La excepción de certificado termina con el scan.
        $this->assertNull(Fetcher::certificateError('hotel.com'));
    }

    public static function unusablePages(): array
    {
        return [
            'error del servidor' => [500, '<html><body>Error</body></html>', [], '500'],
            'no existe' => [404, '<html><body>No</body></html>', [], '404'],
            'captcha' => [403, '<html><head><title>Just a moment...</title></head></html>', ['cf-mitigated' => 'challenge'], 'Cloudflare'],
        ];
    }

    #[Test]
    #[DataProvider('unusablePages')]
    public function an_error_or_block_page_never_becomes_a_report(int $status, string $html, array $headers, string $expected): void
    {
        $this->serve('https://hotel.com/', $html, $status, $headers + ['content-type' => 'text/html']);
        foreach (['es', 'en'] as $lang) {
            Translator::setLang($lang);
            try {
                $this->audit();
                $this->fail('Se creó un informe');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
        }
    }
}
