<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Módulo SEO. */
final class SeoAnalyzerTest extends ScanTestCase
{
    private function analyze(string $head = '', string $body = '', string $url = 'https://sitio.com/', array $headers = []): array
    {
        return (new SeoAnalyzer($url, "<!doctype html><html lang=\"es\"><head>$head</head><body>$body</body></html>", $headers))->analyze();
    }

    // ─── Indexación ─────────────────────────────────────────────────────

    public static function robotsDirectives(): array
    {
        return [
            'sin nada' => ['', '', 100],
            'permitido' => ['<meta name="robots" content="index, follow, max-image-preview:large">', '', 100],
            'etiqueta' => ['<meta name="robots" content="NOINDEX,follow">', '', 5],
            'googlebot además de robots' => ['<meta name="robots" content="index"><meta name="googlebot" content="noindex">', '', 5],
            'none equivale a noindex' => ['<meta name="robots" content="none">', '', 5],
            'header' => ['', 'noindex, nofollow', 5],
            'header para google' => ['', 'otrobot: nofollow, googlebot: noindex', 5],
            'header para otro buscador' => ['', 'otrobot: noindex, nofollow', 100],
            'fecha de retiro' => ['', 'unavailable_after: 25 Jun 2030 15:00:00 PST', 100],
            'nofollow' => ['<meta name="robots" content="nofollow">', '', 60],
        ];
    }

    #[Test]
    #[DataProvider('robotsDirectives')]
    public function indexing_blocks_are_read_from_tags_and_headers(string $head, string $header, int $score): void
    {
        $module = $this->analyze($head, '', 'https://sitio.com/', $header === '' ? [] : ['x-robots-tag' => $header]);
        $this->assertSame($score, $this->metric($module, 'meta_robots')['score']);
    }

    public static function robotsFiles(): array
    {
        return [
            'bloquea todo' => ["User-agent: *\nDisallow: /", 5],
            'solo bloquea bots de IA' => ["User-agent: GPTBot\nDisallow: /\n\nUser-agent: *\nDisallow: /wp-admin/", 100],
            'googlebot tiene su propio grupo' => ["User-agent: *\nDisallow: /\n\nUser-agent: Googlebot\nAllow: /", 100],
            'allow de igual largo gana' => ["User-agent: *\nDisallow: /\nAllow: /", 100],
            'solo se permite la portada' => ["User-agent: *\nDisallow: /\nAllow: /$", 100],
            'grupo compartido con comentario' => ["User-agent: bingbot # uno\nUser-agent: googlebot\nDisallow: /*", 5],
            'disallow vacío' => ["User-agent: *\nDisallow:", 100],
        ];
    }

    #[Test]
    #[DataProvider('robotsFiles')]
    public function robots_txt_is_read_like_google_does(string $body, int $score): void
    {
        $this->serve('https://sitio.com/robots.txt', $body, 200, ['content-type' => 'text/plain']);
        $this->assertSame($score, $this->metric($this->analyze(), 'robots')['score']);
    }

    #[Test]
    public function a_home_page_served_everywhere_is_not_a_robots_nor_a_sitemap(): void
    {
        foreach (['robots.txt', 'sitemap.xml', 'sitemap_index.xml', 'wp-sitemap.xml'] as $file) {
            $this->serve("https://sitio.com/$file", '<!DOCTYPE html><html><body>Portada con sitemap y Disallow: /</body></html>', 200, ['content-type' => 'text/html']);
        }
        $module = $this->analyze();
        $this->assertNull($this->metric($module, 'robots')['score']);
        $this->assertFalse($this->metric($module, 'robots')['value']);
        $this->assertSame(65, $this->metric($module, 'sitemap')['score']);
    }

    #[Test]
    public function files_live_at_the_root_even_when_a_subpage_is_audited(): void
    {
        $this->serve('https://sitio.com/robots.txt', "User-agent: *\nDisallow: /blog/\nSitemap: https://sitio.com/mapa.xml.gz");
        $this->serve('https://sitio.com/mapa.xml.gz', gzencode('<?xml version="1.0"?><urlset><url><loc>a</loc></url><url><loc>b</loc></url></urlset>'));
        $module = $this->analyze('', '', 'https://sitio.com/blog/articulo/');
        $this->assertSame(5, $this->metric($module, 'robots')['score']);
        $this->assertSame([100, 2], [$this->metric($module, 'sitemap')['score'], $this->metric($module, 'sitemap')['details']['count']]);
    }

    #[Test]
    public function a_blocked_request_does_not_mean_the_file_is_missing(): void
    {
        foreach (['robots.txt', 'sitemap.xml', 'sitemap_index.xml', 'wp-sitemap.xml', 'favicon.ico'] as $file) $this->serve("https://sitio.com/$file", '', 403);
        $module = $this->analyze();
        foreach (['robots', 'sitemap', 'favicon'] as $id) $this->assertNull($this->metric($module, $id)['score'], $id);
    }

    // ─── Canonical y hreflang ───────────────────────────────────────────

    public static function canonicals(): array
    {
        $link = fn(string ...$urls) => implode('', array_map(fn($u) => "<link rel=\"canonical\" href=\"$u\">", $urls));
        return [
            'la misma, con www y sin barra' => [$link('https://www.sitio.com'), 100],
            'relativa' => [$link('/'), 100],
            'repetida igual' => [$link('https://sitio.com/', 'https://sitio.com'), 100],
            'ninguna' => ['', 75],
            'otra página' => [$link('https://sitio.com/inicio/'), 65],
            'dos distintas' => [$link('https://sitio.com/', 'https://sitio.com/otra'), 55],
            'otro sitio' => [$link('https://pruebas.agencia.com/'), 50],
        ];
    }

    #[Test]
    #[DataProvider('canonicals')]
    public function canonical_problems_are_told_apart(string $head, int $score): void
    {
        $this->assertSame($score, $this->metric($this->analyze($head), 'canonical')['score']);
    }

    #[Test]
    public function hreflang_only_applies_to_sites_in_several_languages(): void
    {
        $this->assertNull($this->findMetric($this->analyze('<title>hreflang</title>'), 'hreflang'));
        $links = fn(string ...$codes) => implode('', array_map(fn($c) => "<link rel=\"alternate\" hreflang=\"$c\" href=\"/$c\">", $codes));
        $this->assertSame(100, $this->metric($this->analyze($links('es', 'en-GB', 'es-419', 'zh-Hant-TW')), 'hreflang')['score']);
        $this->assertSame(70, $this->metric($this->analyze($links('es', 'en-UK')), 'hreflang')['score']);
    }

    // ─── Títulos y encabezados ──────────────────────────────────────────

    public static function titles(): array
    {
        return [['', 40], ['Inicio', 55], ['Hotel Azul', 70], ['Bienvenidos al Hotel Azul', 100], ['Home Depot Colombia', 100], [str_repeat('Hotel ', 14), 85]];
    }

    #[Test]
    #[DataProvider('titles')]
    public function titles_are_judged_by_what_they_say(string $title, int $score): void
    {
        $this->assertSame($score, $this->metric($this->analyze($title === '' ? '' : "<title>$title</title>"), 'title')['score']);
    }

    #[Test]
    public function headings_follow_google_and_not_old_myths(): void
    {
        $this->assertSame(100, $this->metric($this->analyze('', '<h1>Uno</h1><h1>Dos</h1>'), 'h1')['score']);
        $this->assertSame(100, $this->metric($this->analyze('', '<h1><img src="logo.png" alt="Hotel Azul"></h1>'), 'h1')['score']);
        $this->assertSame(65, $this->metric($this->analyze('', '<h1></h1><h2>Dos</h2>'), 'h1')['score']);

        $jump = $this->metric($this->analyze('', '<h1>a</h1><h2>b</h2><h4>c</h4><h3>d</h3>'), 'heading_hierarchy');
        $this->assertNull($jump['score']);
        $this->assertTrue($jump['details']['skipsLevel']);
        // Los niveles existen todos, y volver de H3 a H2 no es un salto.
        $this->assertFalse($this->metric($this->analyze('', '<h1>a</h1><h2>b</h2><h3>c</h3><h2>d</h2>'), 'heading_hierarchy')['details']['skipsLevel']);
    }

    // ─── Imágenes y contenido ───────────────────────────────────────────

    #[Test]
    public function decorative_images_and_tracking_pixels_are_not_missing_alt(): void
    {
        $body = '<img src="a.jpg" alt="Casa"><img src="adorno.svg" alt=""><noscript><img height="1" src="https://facebook.com/tr?id=1"></noscript><img width="1" height="1" src="p.gif">';
        $metric = $this->metric($this->analyze('', $body), 'images_alt');
        $this->assertSame([100, 2, 0], [$metric['score'], $metric['details']['total'], $metric['details']['withoutAlt']]);

        $metric = $this->metric($this->analyze('', $body . '<img src="data:image/gif;base64,A" data-src="/fotos/sala.jpg">'), 'images_alt');
        $this->assertSame([70, ['sala.jpg']], [$metric['score'], $metric['details']['missingExamples']]);
        $this->assertNull($this->metric($this->analyze('', '<p>x</p>'), 'images_alt')['score']);
    }

    #[Test]
    public function accented_words_are_counted_and_shown_whole(): void
    {
        $text = str_repeat('atención médica información ', 40);
        $module = $this->analyze('', "<p>$text</p>");
        $this->assertSame(120, $this->metric($module, 'content_length')['value']);
        $keywords = $this->metric($module, 'keyword_density');
        $this->assertNull($keywords['score']);
        $this->assertSame(['atención' => 40, 'médica' => 40, 'información' => 40], $keywords['details']['topWords']);
    }

    // ─── Compartir y datos estructurados ────────────────────────────────

    #[Test]
    public function twitter_uses_open_graph_when_its_tags_are_missing(): void
    {
        $head = '<meta property="og:title" content="A"><meta property="og:description" content="B"><meta property="og:image" content="c.jpg"><meta name="twitter:card" content="summary_large_image">';
        $module = $this->analyze($head);
        $this->assertSame(100, $this->metric($module, 'open_graph')['score']);
        $twitter = $this->metric($module, 'twitter_cards');
        $this->assertSame([null, 4, ''], [$twitter['score'], $twitter['value'], $twitter['recommendation']]);

        $this->assertSame([60, 70], [
            $this->metric($this->analyze(), 'open_graph')['score'],
            $this->metric($this->analyze('<meta property="og:title" content="A"><meta property="og:description" content="B">'), 'open_graph')['score'],
        ]);
    }

    public static function schemas(): array
    {
        $ld = fn(string $json) => "<script type=\"application/ld+json\">$json</script>";
        return [
            'lista de objetos' => [$ld('[{"@type":"Dentist"},{"@type":["Organization","Brand"]}]'), 100, ['Dentist', 'Organization', 'Brand']],
            'anidado' => [$ld('{"@graph":[{"@type":"WebPage","publisher":{"@type":"https://schema.org/Hotel"}}]}'), 100, ['WebPage', 'Hotel']],
            'microdatos' => ['<div itemscope itemtype="https://schema.org/Product"></div>', 100, ['Product']],
            'RDFa' => ['<div vocab="https://schema.org/" typeof="Event"></div>', 100, ['Event']],
            'json roto' => [$ld('{"@type":"Product",}'), 60, []],
            'nada' => ['', 70, []],
        ];
    }

    #[Test]
    #[DataProvider('schemas')]
    public function every_structured_data_format_is_read(string $html, int $score, array $types): void
    {
        $metric = $this->metric($this->analyze('', $html), 'structured_data');
        $this->assertSame([$score, $types], [$metric['score'], $metric['details']['types']]);
    }

    #[Test]
    public function previews_and_feeds_never_change_the_score(): void
    {
        $module = $this->analyze('<title>Hotel Azul en Cartagena</title><link rel="alternate" type="application/rss+xml" href="/feed/">');
        $this->assertNull($this->metric($module, 'serp_preview')['score']);
        $this->assertSame('Hotel Azul en Cartagena', $this->metric($module, 'serp_preview')['details']['title']);
        $this->assertNull($this->metric($module, 'rss_feeds')['score']);
        $this->assertNull($this->findMetric($this->analyze(), 'rss_feeds'));
    }

    #[Test]
    public function an_undeclared_favicon_is_looked_up_at_the_root(): void
    {
        $this->serve('https://sitio.com/favicon.ico', "\0\0\1\0icono", 200, ['content-type' => 'image/x-icon']);
        $this->assertSame(100, $this->metric($this->analyze(), 'favicon')['score']);
        $this->serve('https://sitio.com/favicon.ico', '<html></html>', 200, ['content-type' => 'text/html']);
        $this->assertSame(75, $this->metric($this->analyze(), 'favicon')['score']);
    }
}
