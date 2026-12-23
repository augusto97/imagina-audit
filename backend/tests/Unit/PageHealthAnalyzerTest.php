<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Salud técnica de la página. */
final class PageHealthAnalyzerTest extends ScanTestCase
{
    private function analyze(string $html, string $url = 'https://sitio.com/', array $headers = [], array $soft404 = []): array
    {
        return (new PageHealthAnalyzer($url, $html, $headers, $soft404))->analyze();
    }

    private static function page(string $body, string $head = ''): string
    {
        return "<!DOCTYPE html><html><head><meta charset=\"utf-8\"><title>Hola</title>$head</head><body>$body</body></html>";
    }

    // ─── Contenido mixto ────────────────────────────────────────────────

    public static function mixedContent(): array
    {
        return [
            'un enlace no es contenido mixto' => ['<a href="http://otro.com/">Otro</a><p>http://otro.com/a.js</p>', 100],
            'canonical y perfiles tampoco' => ['<link rel="canonical" href="http://sitio.com/"><link rel="profile" href="http://gmpg.org/xfn/11">', 100],
            'imagen' => ['<img src="http://sitio.com/a.jpg">', 75],
            'formulario' => ['<form action="http://sitio.com/enviar"></form>', 65],
            'script' => ['<script src="http://sitio.com/a.js"></script>', 45],
            'estilos en mayúsculas' => ['<link rel="StyleSheet" href="HTTP://sitio.com/a.css">', 45],
        ];
    }

    #[Test]
    #[DataProvider('mixedContent')]
    public function only_files_loaded_by_the_page_are_mixed_content(string $body, int $score): void
    {
        $this->assertSame($score, $this->metric($this->analyze(self::page($body)), 'mixed_content')['score']);
    }

    #[Test]
    public function upgrade_insecure_requests_solves_mixed_content(): void
    {
        $html = self::page('<script src="http://sitio.com/a.js"></script>');
        $this->assertSame(100, $this->metric($this->analyze($html, 'https://sitio.com/', ['content-security-policy' => 'upgrade-insecure-requests']), 'mixed_content')['score']);
        $this->assertNull($this->findMetric($this->analyze($html, 'http://sitio.com/'), 'mixed_content'));
    }

    // ─── Recursos ───────────────────────────────────────────────────────

    #[Test]
    public function only_a_real_404_is_a_broken_file(): void
    {
        $body = '<img src="/falta.png"><img src="/ok.png"><img src="/prohibido.png"><img src="/lento.png"><script src="/cdn-cgi/scripts/x.js"></script><img src="data:image/gif;base64,AA">';
        $this->serve('https://sitio.com/falta.png', '', 404);
        $this->serve('https://sitio.com/ok.png', 'x');
        $this->serve('https://sitio.com/prohibido.png', '', 403);
        $this->serve('https://sitio.com/lento.png', '', 0);
        $metric = $this->metric($this->analyze(self::page($body)), 'broken_resources');
        $this->assertSame([75, 3], [$metric['score'], $metric['details']['checked']]);
        $this->assertSame([['url' => '/falta.png', 'type' => 'image', 'status' => 404]], $metric['details']['broken']);
    }

    // ─── Con y sin www ──────────────────────────────────────────────────

    #[Test]
    public function a_redirect_in_two_steps_still_reaches_the_site(): void
    {
        $this->serve('https://www.sitio.com/', '', 301, ['location' => 'https://www.sitio.com/es/']);
        $this->serve('https://www.sitio.com/es/', '', 302, ['location' => 'https://sitio.com/es/']);
        $this->serve('https://sitio.com/es/', 'hola');
        $this->assertSame(100, $this->metric($this->analyze(self::page('')), 'url_resolution')['score']);
    }

    #[Test]
    public function a_subdomain_does_not_need_www(): void
    {
        $this->assertNull($this->findMetric($this->analyze(self::page(''), 'https://developer.sitio.com/ayuda/'), 'url_resolution'));
        $this->assertSame([], PageHealthAnalyzer::requests('https://developer.sitio.com/ayuda/'));
    }

    #[Test]
    public function missing_repeated_and_blocked_twins_are_told_apart(): void
    {
        $this->serve('https://www.sitio.com/', '', 0);
        $this->serve('http://www.sitio.com/', '', 0);
        $this->assertSame(75, $this->metric($this->analyze(self::page('')), 'url_resolution')['score']);

        $this->serve('https://www.sitio.com/', self::page(''));
        $this->assertSame(65, $this->metric($this->analyze(self::page('')), 'url_resolution')['score']);

        $canonical = '<link rel="canonical" href="https://sitio.com/">';
        $this->serve('https://www.sitio.com/', self::page('', $canonical));
        $this->assertSame(100, $this->metric($this->analyze(self::page('', $canonical)), 'url_resolution')['score']);

        $this->serve('https://www.sitio.com/', '', 403);
        $this->assertNull($this->metric($this->analyze(self::page('')), 'url_resolution')['score']);
    }

    // ─── 404 ────────────────────────────────────────────────────────────

    #[Test]
    public function missing_pages_are_scored_by_what_the_server_says(): void
    {
        $score = fn(int $status) => $this->metric($this->analyze(self::page(''), 'https://sitio.com/', [], ['status' => $status]), 'custom_404')['score'];
        $this->assertSame([100, 100, 60, 75, null], [$score(404), $score(410), $score(200), $score(302), $score(403)]);
        $this->assertNull($this->findMetric($this->analyze(self::page('')), 'custom_404'));
    }

    // ─── Estructura ─────────────────────────────────────────────────────

    #[Test]
    public function inline_styles_and_optional_tags_are_not_errors(): void
    {
        $html = '<!doctype html><html><head><title>A</title><script>var x="<body><title>";</script><body>' . str_repeat('<p style="color:red">a', 60) . '<svg><title>Icono</title></svg>';
        $metric = $this->metric($this->analyze($html), 'html_errors');
        $this->assertSame([100, 60], [$metric['score'], $metric['details']['inlineStyles']]);

        $this->assertNull($this->metric($this->analyze(self::page('<center>a</center>')), 'html_errors')['score']);
        $this->assertSame(75, $this->metric($this->analyze(self::page('', '<title>B</title>')), 'html_errors')['score']);
    }

    #[Test]
    public function charset_and_doctype_accept_every_valid_form(): void
    {
        $xhtml = '<?xml version="1.0"?><!-- x --><!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Strict//EN" "x"><html><head></head></html>';
        $module = $this->analyze($xhtml, 'https://sitio.com/', ['content-type' => 'text/html; charset=utf-8']);
        $this->assertSame([100, 100], [$this->metric($module, 'doctype')['score'], $this->metric($module, 'charset')['score']]);

        $module = $this->analyze('<html><head></head><body></body></html>');
        $this->assertSame([65, 65], [$this->metric($module, 'doctype')['score'], $this->metric($module, 'charset')['score']]);
    }

    #[Test]
    public function rare_defects_are_only_mentioned_when_present(): void
    {
        $module = $this->analyze(self::page('<noscript><meta http-equiv="refresh" content="0;url=/sin-js"></noscript>', '<meta http-equiv="refresh" content="300">'));
        $this->assertNull($this->findMetric($module, 'meta_refresh'));
        $this->assertNull($this->findMetric($module, 'frames'));

        $module = $this->analyze('<html><head><meta http-equiv="Refresh" content="0; URL=/nuevo/"></head><frameset></frameset></html>');
        $this->assertSame([60, 45], [$this->metric($module, 'meta_refresh')['score'], $this->metric($module, 'frames')['score']]);
    }

    #[Test]
    public function links_are_only_informative(): void
    {
        $metric = $this->metric($this->analyze(self::page('<a href="/a">A</a><a href="https://blog.sitio.com/">B</a><a href="https://otro.com" rel="nofollow">C</a><a href="tel:1">D</a><a href="#x">E</a>')), 'link_stats');
        $this->assertNull($metric['score']);
        $this->assertSame([3, 2, 1, 1], [$metric['details']['total'], $metric['details']['internal'], $metric['details']['external'], $metric['details']['nofollow']]);
    }
}
