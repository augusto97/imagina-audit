<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

require_once __DIR__ . '/../Support/ScanTestCase.php';

/** Páginas hechas para atascar el análisis y direcciones que se hacen pasar por otras. */
final class HardeningTest extends ScanTestCase
{
    // ─── IP del visitante ───────────────────────────────────────────────

    public static function visitors(): array
    {
        return [
            'directo' => [['REMOTE_ADDR' => '203.0.113.7'], '203.0.113.7'],
            'cabeceras inventadas sin intermediario' => [['REMOTE_ADDR' => '203.0.113.7', 'HTTP_CF_CONNECTING_IP' => '1.2.3.4', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4'], '203.0.113.7'],
            'Cloudflare' => [['REMOTE_ADDR' => '172.70.1.9', 'HTTP_CF_CONNECTING_IP' => '198.51.100.4'], '198.51.100.4'],
            'Cloudflare por IPv6' => [['REMOTE_ADDR' => '2a06:98c1:10::1', 'HTTP_CF_CONNECTING_IP' => '2001:db8::7'], '2001:db8::7'],
            'fuera de la red de Cloudflare por poco' => [['REMOTE_ADDR' => '172.72.0.1', 'HTTP_CF_CONNECTING_IP' => '198.51.100.4'], '172.72.0.1'],
            'Cloudflare con una cabecera rota' => [['REMOTE_ADDR' => '172.70.1.9', 'HTTP_CF_CONNECTING_IP' => 'x'], '172.70.1.9'],
            'nginx local: vale la última' => [['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 203.0.113.7'], '203.0.113.7'],
            'Cloudflare y después nginx local' => [['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9, 172.70.1.9', 'HTTP_CF_CONNECTING_IP' => '198.51.100.4'], '198.51.100.4'],
            'la app llamándose a sí misma' => [['REMOTE_ADDR' => '127.0.0.1'], '127.0.0.1'],
            'sin dirección' => [[], 'unknown'],
        ];
    }

    #[Test, DataProvider('visitors')]
    public function visitor_ip_is_only_taken_from_trusted_proxies(array $server, string $ip): void
    {
        $this->assertSame($ip, ClientIp::get($server));
    }

    #[Test]
    public function unknown_proxies_are_reported(): void
    {
        $this->assertTrue(ClientIp::behindUnknownProxy(['REMOTE_ADDR' => '192.0.2.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7']));
        $this->assertFalse(ClientIp::behindUnknownProxy(['REMOTE_ADDR' => '203.0.113.7']));
        $this->assertFalse(ClientIp::behindUnknownProxy(['REMOTE_ADDR' => '172.70.1.9', 'HTTP_X_FORWARDED_FOR' => '203.0.113.7', 'HTTP_CF_CONNECTING_IP' => '203.0.113.7']));
    }

    // ─── Páginas preparadas ─────────────────────────────────────────────

    #[Test]
    public function blocks_are_removed_like_a_browser_reads_them(): void
    {
        $cases = [
            'a<script>x<b>1</b></script>b' => 'ab',
            'a<SCRIPT src="x">x</Script >b' => 'ab',
            'a<!-- <script> -->b<script>1</script>c' => 'abc',
            'a<pre>1</pre>b<pre>2</pre>c' => 'abc',
            'a<script>sin cerrar' => 'a<script>sin cerrar',
            'a<script>sin cerrar<pre>x</pre>b' => 'a<script>sin cerrarb',
            'a<scripty>x</scripty>b' => 'a<scripty>x</scripty>b',
            'ñ<pre>é</pre>ü' => 'ñü',
        ];
        foreach ($cases as $html => $expected) {
            $this->assertSame($expected, HtmlParser::withoutBlocks($html, ['!--', 'script', 'pre']), $html);
        }
    }

    #[Test]
    public function raw_title_ignores_the_rest(): void
    {
        $this->assertSame('Farmacia', HtmlParser::rawTitle('<html><TITLE class="x">Farmacia</title><title>Otro</title>'));
        $this->assertSame('', HtmlParser::rawTitle('<title>sin cerrar'));
    }

    #[Test]
    public function normal_pages_are_not_touched(): void
    {
        $code = 'for(i=0;i<a.length;i++){' . str_repeat('if(a[i]<b&&c>d){e=[1,2,3]}', 400) . '}';
        $html = "<html><head><script>$code</script></head><body><img src=\"data:image/png;base64," . str_repeat('A', 90000) . '"><p>Hola</p></body></html>';
        $this->assertSame($html, HtmlParser::tame($html));
    }

    #[Test]
    public function the_visible_text_keeps_the_reading_order(): void
    {
        $parser = (new HtmlParser())->loadHtml('<body><h1>Uno</h1><p>dos <b>tres</b> cuatro</p><script>no</script><ul><li>cinco</li><li>seis</li></ul></body>');
        $this->assertSame('Uno dos tres cuatro cinco seis', $parser->getTextContent());
    }

    #[Test]
    public function the_tree_is_shared_only_for_the_same_page(): void
    {
        $a = (new HtmlParser())->loadHtml('<title>A</title>');
        $b = (new HtmlParser())->loadHtml('<title>B</title>');
        $this->assertSame('A', $a->getTitle());
        $this->assertSame('B', $b->getTitle());
        $this->assertSame($b->dom(), (new HtmlParser())->loadHtml('<title>B</title>')->dom());
        HtmlParser::forget();
        $this->assertNotSame($b->dom(), (new HtmlParser())->loadHtml('<title>B</title>')->dom());
    }

    public static function hostile(): array
    {
        return array_map(fn($unit) => [$unit], ['<script>', '<pre>', '<svg><a>', '<!--a-->', '<meta', '<link ', '<title>', '<p']);
    }

    /** Antes el tiempo crecía con el cuadrado del tamaño: 9 s con medio mega. */
    #[Test, DataProvider('hostile')]
    public function crafted_pages_do_not_stall_the_scan(string $unit): void
    {
        $html = '<!doctype html><html><head><title>x</title></head><body>' . str_repeat($unit, intdiv(3 * 1048576, strlen($unit)));
        $this->serve('https://example.com', $html, 200, ['content-type' => 'text/html; charset=utf-8']);
        $start = microtime(true);
        $page = PageLoader::load('https://example.com');
        WpExposureChecker::phpErrors($page['body']);
        (new PageHealthAnalyzer('https://example.com', $page['body'], []))->analyze();
        (new SecurityMalwareChecker($page['body'], 'example.com'))->check();
        $this->assertLessThan(5.0, microtime(true) - $start);
    }

    #[Test]
    public function sitemap_addresses_are_read_with_and_without_cdata(): void
    {
        $xml = "<urlset><url><loc>\n https://a.test/1 \n</loc></url><url><loc><![CDATA[https://a.test/2?x=1&y=2]]></loc></url><url><image:loc>https://a.test/3.png</image:loc></url></urlset>";
        preg_match_all('#<(?:\w+:)?loc>\s*+(?:<!\[CDATA\[)?([^<\]]*+)(?:\]\]>)?\s*+</(?:\w+:)?loc>#i', $xml, $m);
        $this->assertSame(['https://a.test/1', 'https://a.test/2?x=1&y=2', 'https://a.test/3.png'], array_map('trim', $m[1]));
        $this->assertStringContainsString('([^<\]]*+)', (string) file_get_contents(__DIR__ . '/../../lib/SiteAudit.php'));
    }
}
