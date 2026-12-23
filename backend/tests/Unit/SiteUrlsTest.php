<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\Test;

/** De dónde cuelga cada archivo según la página auditada. */
final class SiteUrlsTest extends ScanTestCase
{
    #[Test]
    public function inner_pages_use_the_site_root(): void
    {
        $u = SiteUrls::detect('https://sitio.com/blog/articulo', '<link rel="stylesheet" href="https://sitio.com/wp-content/themes/astra/style.css">');
        $this->assertSame('https://sitio.com', $u->origin);
        $this->assertSame('https://sitio.com', $u->wpSite);
        $this->assertSame('https://sitio.com/wp-json/wp/v2/users', $u->rest('wp/v2/users'));
        $this->assertTrue($u->hasWordPressMarkup);
    }

    #[Test]
    public function wordpress_in_a_subfolder_keeps_its_folder(): void
    {
        $html = '<link rel="https://api.w.org/" href="https://sitio.com/wp-json/" />'
            . '<link rel="EditURI" type="application/rsd+xml" title="RSD" href="https://sitio.com/cms/xmlrpc.php?rsd" />';
        $u = SiteUrls::detect('https://sitio.com/', $html);
        $this->assertSame('https://sitio.com/cms', $u->wpSite);
        $this->assertSame('https://sitio.com', $u->wpHome);

        $u = SiteUrls::detect('https://sitio.com/blog', '<script src="/blog/wp-includes/js/jquery/jquery.min.js"></script>');
        $this->assertSame('https://sitio.com/blog', $u->wpSite);
        $this->assertSame('https://sitio.com', $u->origin);
    }

    #[Test]
    public function plain_permalinks_use_rest_route(): void
    {
        $u = SiteUrls::detect('https://sitio.com/', '<link rel="https://api.w.org/" href="https://sitio.com/index.php?rest_route=/" />');
        $this->assertSame('https://sitio.com/index.php?rest_route=/wp/v2/users', $u->rest('wp/v2/users'));
        $this->assertSame('https://sitio.com', $u->wpHome);
    }

    #[Test]
    public function an_image_from_another_wordpress_does_not_make_the_site_wordpress(): void
    {
        $html = '<img src="https://otroblog.com/wp-content/uploads/2020/01/foto.jpg"><a href="https://otroblog.com/wp-content/plugins/x/doc.pdf">doc</a>';
        $this->assertFalse(SiteUrls::detect('https://spa.com/', $html)->hasWordPressMarkup);
        // Pero una hoja de estilos de un tema servida por CDN sí lo es.
        $this->assertTrue(SiteUrls::detect('https://sitio.com/', '<link rel="stylesheet" href="https://x.b-cdn.net/wp-content/themes/a/style.css">')->hasWordPressMarkup);
    }
}
