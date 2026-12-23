<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Módulo de conversión. */
final class ConversionAnalyzerTest extends ScanTestCase
{
    private const GTM = 'https://www.googletagmanager.com/gtm.js?id=GTM-ABC1234';
    private const GTM_HTML = '<script>(function(w,d,s,l,i){})(window,document,"script","dataLayer","GTM-ABC1234");</script>';

    private function analyze(string $body): array
    {
        return (new ConversionAnalyzer("<html><body>$body</body></html>", 'https://sitio.com/'))->analyze();
    }

    // ─── Medición ───────────────────────────────────────────────────────

    #[Test]
    public function analytics_inside_tag_manager_is_found(): void
    {
        // Fragmentos con la forma real de un contenedor publicado.
        $this->serve(self::GTM, '{"function":"__c","vtp_value":"G-ABCD123456"},{"vtp_html":"\u003Cscript\u003Ea(\"config\",\"AW-123456789\")"}');
        $module = $this->analyze(self::GTM_HTML);
        $this->assertSame(100, $this->metric($module, 'analytics')['score']);
        $this->assertSame(['Google Ads'], $this->metric($module, 'google_ads')['details']['detected']);
        $this->assertSame(['GTM-ABC1234'], $this->metric($module, 'tag_manager')['details']['detected']);
    }

    #[Test]
    public function a_javascript_application_may_hide_its_analytics(): void
    {
        $this->assertSame(55, $this->metric($this->analyze('<p>Hola</p>'), 'analytics')['score']);
        $this->assertNull($this->metric($this->analyze('<script src="/_next/static/immutable/chunks/2vuo.js"></script>'), 'analytics')['score']);
    }

    #[Test]
    public function an_unreadable_container_is_not_a_missing_analytics(): void
    {
        $this->serve(self::GTM, '', 503);
        $this->assertNull($this->metric($this->analyze(self::GTM_HTML), 'analytics')['score']);

        $this->serve(self::GTM, '{"function":"__c","vtp_value":"otra cosa"}');
        $this->assertSame(55, $this->metric($this->analyze(self::GTM_HTML), 'analytics')['score']);
    }

    public static function analytics(): array
    {
        return [
            'GA4' => ['<script async src="https://www.googletagmanager.com/gtag/js?id=G-ABCD123456"></script>', 100],
            'GA4 retrasado por la cache' => ['<script type="rocketlazyloadscript" data-rocket-src="https://www.googletagmanager.com/gtag/js?id=G-ABCD123456"></script>', 100],
            'Matomo' => ['<script>u="//stats.sitio.com/";g.src=u+"matomo.js"</script>', 100],
            'Universal Analytics, apagado' => ["<script>ga('create', 'UA-1234567-1', 'auto');</script>", 55],
            'nada' => ['<p>hola</p>', 55],
        ];
    }

    #[Test]
    #[DataProvider('analytics')]
    public function measurement_tools_are_recognized(string $html, int $score): void
    {
        $this->assertSame($score, $this->metric($this->analyze($html), 'analytics')['score']);
    }

    // ─── Palabras sueltas que antes contaban como herramientas ──────────

    #[Test]
    public function plain_words_are_not_tools(): void
    {
        $module = $this->analyze('<p>Un intercom para edificios, un atidio, algo formidable y newsletters. LAW-1234567890</p>'
            . '<a href="https://www.fedex.com/es">FedEx</a><a href="https://es.wix.com/">Wix</a><a href="https://www.facebook.com/sharer/sharer.php?u=x">Compartir</a>');
        foreach (['chat', 'email_marketing', 'social_media'] as $id) $this->assertSame([], $this->metric($module, $id)['details']['detected'], $id);
        foreach (['google_ads', 'facebook_pixel', 'push_notifications', 'tag_manager'] as $id) $this->assertNull($this->findMetric($module, $id), $id);
    }

    #[Test]
    public function marketing_choices_never_subtract_points(): void
    {
        $module = $this->analyze('<a href="tel:+571234567">Llámanos</a><a href="/privacidad">Privacidad</a><script src="https://plausible.io/js/script.js"></script>');
        $this->assertSame(100, $module['score']);
        $this->assertNull($this->metric($module, 'chat')['score']);
        $this->assertNotSame('', $this->metric($module, 'chat')['recommendation']);
    }

    // ─── Contacto y textos legales ──────────────────────────────────────

    public static function contacts(): array
    {
        return [
            ['<a href="https://wa.me/573001234567">Escríbenos</a>', 100],
            ['<a href="mailto:a@sitio.com">Correo</a>', 100],
            ['<a href="/contacto/">Contacto</a>', 100],
            ['<form><input type="email" name="correo"><textarea name="mensaje"></textarea></form>', 100],
            ['<form role="search"><input type="search" name="s"></form>', 55],
            ['<form><input type="email"><input type="password"></form>', 55],
        ];
    }

    #[Test]
    #[DataProvider('contacts')]
    public function any_way_to_get_in_touch_counts_and_a_search_box_does_not(string $html, int $score): void
    {
        $this->assertSame($score, $this->metric($this->analyze($html), 'forms')['score']);
    }

    public static function legalPages(): array
    {
        return [
            ['<a href="/terminos/politica-de-tratamiento-de-datos">Tratamiento de datos</a>', 100],
            ['<a href="/p/123">Política de Privacidad</a>', 100],
            ['<a href="/t%C3%A9rminos">Ver</a>', 100],
            ['<a href="/p/9">Términos y condiciones</a><script src="https://connect.facebook.net/es_LA/fbevents.js"></script>', 85],
            ['<a href="/p/9">Términos</a><script src="https://connect.facebook.net/es_LA/fbevents.js"></script><div id="cookie-law-info-bar"></div>', 100],
            ['<a href="/p/9">Términos</a><script src="https://plausible.io/js/script.js"></script>', 100],
            ['<a href="/about/privacy/">Privacy</a>', 100],
            ['<a href="/blog">Blog</a>', 60],
        ];
    }

    #[Test]
    #[DataProvider('legalPages')]
    public function legal_pages_are_found_in_spanish_too(string $html, int $score): void
    {
        $metric = $this->metric($this->analyze($html), 'cookies_legal');
        $this->assertSame($score, $metric['score']);
        $this->assertStringNotContainsStringIgnoringCase('incumplimiento', $metric['description']);
    }
}
