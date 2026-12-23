<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Módulo WordPress: un caso por cada falso positivo o negativo corregido. */
final class WordPressDetectorTest extends ScanTestCase
{
    private const HOME = 'https://sitio.com/';
    private const THEME_CSS = '<link rel="stylesheet" href="https://sitio.com/wp-content/themes/astra/style.css?ver=6.7.2">';

    private function analyze(string $html, string $url = self::HOME, array $headers = []): array
    {
        return (new WordPressDetector($url, $html, $headers))->analyze();
    }

    private function serveCoreVersions(): void
    {
        $this->serveJson(WpCoreVersion::spec()['url'], ['offers' => [['version' => '7.2'], ['version' => '7.1.3'], ['version' => '6.7.12']]]);
    }

    private function servePlugin(string $slug, array $data, int $status = 200): void
    {
        $this->serveJson(WpExtensions::pluginInfoSpec($slug)['url'], $data + ['slug' => $slug], $status);
    }

    private static function asset(string $slug, string $file = 'style.css', string $ver = ''): string
    {
        return "<link rel=\"stylesheet\" href=\"https://sitio.com/wp-content/plugins/$slug/$file" . ($ver !== '' ? "?ver=$ver" : '') . '">';
    }

    // ─── Detección ──────────────────────────────────────────────────────

    #[Test]
    public function an_app_that_answers_200_to_everything_is_not_wordpress(): void
    {
        $spa = '<!doctype html><html><body><div id="root"></div></body></html>';
        $this->serve('~^https://sitio\.com/~', $spa);
        $module = $this->analyze($spa . '<img src="https://blog-ajeno.com/wp-content/uploads/a.jpg">');
        $this->assertNull($module['score']);
        $this->assertSame(['wp_detected'], array_column($module['metrics'], 'id'));
    }

    #[Test]
    public function a_wordpress_that_hides_its_paths_is_recognized_by_its_api(): void
    {
        $this->serveJson('https://sitio.com/wp-json/', ['name' => 'Sitio', 'namespaces' => ['oembed/1.0', 'wp/v2']]);
        $detector = new WordPressDetector(self::HOME, '<html><body>hola</body></html>', []);
        $detector->analyze();
        $this->assertTrue($detector->isWordPress());
    }

    // ─── Versión del núcleo ─────────────────────────────────────────────

    public static function versions(): array
    {
        return [
            'vigente' => ['7.2', 100],
            'rama anterior con todos los parches' => ['7.1.3', 80],
            'rama vieja con todos los parches' => ['6.7.12', 60],
            'rama vieja sin parches' => ['6.7.2', 50],
            'rama que ya no recibe parches' => ['4.9.1', 50],
        ];
    }

    #[Test]
    #[DataProvider('versions')]
    public function core_version_is_compared_with_wordpress_org(string $version, int $score): void
    {
        $this->serveCoreVersions();
        $m = $this->metric($this->analyze("<meta name=\"generator\" content=\"WordPress $version\" />"), 'wp_version');
        $this->assertSame($score, $m['score']);
        $this->assertSame('7.2', $m['details']['latestVersion']);
    }

    #[Test]
    public function unknown_versions_are_not_verifiable(): void
    {
        $this->serveCoreVersions();
        $hidden = $this->metric($this->analyze(self::THEME_CSS), 'wp_version');
        $this->assertNull($hidden['score']);
        $this->assertSame('No verificable', $hidden['displayValue']);

        $this->serve(WpCoreVersion::spec()['url'], '', 500);
        Fetcher::endScan();
        $this->assertNull($this->metric($this->analyze('<meta name="generator" content="WordPress 6.7.2" />'), 'wp_version')['score']);
    }

    #[Test]
    public function version_is_read_from_core_assets_but_not_from_libraries(): void
    {
        $detect = function (string $html): ?string {
            $d = new WordPressDetector(self::HOME, $html, []);
            $d->analyze();
            return $d->getDetectedWpVersion();
        };
        $this->assertSame('6.8.1', $detect('<link rel="stylesheet" href="/wp-includes/css/dist/block-library/style.min.css?ver=6.8.1">'));
        $this->assertNull($detect('<script src="/wp-includes/js/jquery/jquery.min.js?ver=3.7.1"></script>'));
    }

    // ─── Plugins ────────────────────────────────────────────────────────

    #[Test]
    public function plugins_without_a_known_version_are_not_declared_up_to_date(): void
    {
        $this->servePlugin('jetpack', ['name' => 'Jetpack', 'version' => '14.0', 'versions' => ['14.0' => '']]);
        $m = $this->metric($this->analyze(self::asset('jetpack')), 'wp_plugins');
        $this->assertNull($m['score']);
        $this->assertStringNotContainsString('al día', $m['displayValue']);
    }

    #[Test]
    public function outdated_plugins_are_listed_with_both_versions(): void
    {
        $this->servePlugin('contact-form-7', ['name' => 'Contact Form 7', 'version' => '6.1', 'versions' => ['5.8' => '', '6.1' => '']]);
        $this->serve('https://sitio.com/wp-content/plugins/contact-form-7/readme.txt', "=== Contact Form 7 ===\nTested up to: 6.4\nStable tag: 5.8\n");
        $m = $this->metric($this->analyze(self::asset('contact-form-7')), 'wp_plugins');
        $this->assertSame(85, $m['score']);
        $this->assertStringContainsString('Contact Form 7 5.8 → 6.1', $m['description']);
        $this->assertSame('readme', $m['details']['plugins'][0]['versionSource']);
    }

    #[Test]
    public function asset_versions_count_only_if_that_plugin_version_was_released(): void
    {
        $versions = ['3.24.1' => '', '3.25.4' => ''];
        $this->servePlugin('elementor', ['name' => 'Elementor', 'version' => '3.25.4', 'versions' => $versions]);
        $this->serveCoreVersions();
        $html = '<meta name="generator" content="WordPress 6.7.2">';
        $plugin = fn(string $assets) => $this->metric($this->analyze($html . $assets), 'wp_plugins')['details']['plugins'][0];

        // La versión de una librería incluida o la de WordPress no es la del plugin.
        $this->assertNull($plugin(self::asset('elementor', 'lib/swiper.css', '8.4.5') . self::asset('elementor', 'a.css', '6.7.2'))['detectedVersion']);
        $p = $plugin(self::asset('elementor', 'lib/swiper.css', '8.4.5') . self::asset('elementor', 'frontend.css', '3.24.1'));
        $this->assertSame(['3.24.1', 'assets', true], [$p['detectedVersion'], $p['versionSource'], $p['outdated']]);
    }

    #[Test]
    public function plugins_are_found_by_the_marks_they_leave_in_the_page(): void
    {
        $html = self::THEME_CSS . '<!-- This site is optimized with the Yoast SEO plugin v22.5 - https://yoast.com/ -->'
            . '<meta name="generator" content="Powered by Slider Revolution 6.5.8 - responsive" />';
        $plugins = array_column($this->metric($this->analyze($html), 'wp_plugins')['details']['plugins'], 'detectedVersion', 'slug');
        $this->assertSame(['revslider' => '6.5.8', 'wordpress-seo' => '22.5'], $plugins);
    }

    #[Test]
    public function files_linked_from_another_wordpress_are_not_plugins_of_this_site(): void
    {
        $html = self::THEME_CSS . '<a href="https://otro.com/wp-content/plugins/pdf-viewer/manual.pdf">Manual</a>'
            . '<script src="https://cdn.ejemplo.net/wp-content/plugins/wpforms-lite/app.js"></script>';
        $this->assertSame(['wpforms-lite'], array_column($this->metric($this->analyze($html), 'wp_plugins')['details']['plugins'], 'slug'));
    }

    #[Test]
    public function closed_and_abandoned_plugins_are_reported(): void
    {
        $this->servePlugin('retirado', ['error' => 'closed', 'name' => 'Retirado', 'closed' => true, 'closed_date' => '2021-01-30', 'reason' => 'security-issue'], 404);
        $this->servePlugin('viejo', ['name' => 'Viejo', 'version' => '1.0', 'last_updated' => '2019-03-01 1:56pm GMT']);
        $this->servePlugin('activo', ['name' => 'Activo', 'version' => '2.0', 'last_updated' => date('Y-m-d') . ' 1:56pm GMT']);
        $this->servePlugin('premium', ['error' => 'Plugin not found.'], 404);

        $all = self::asset('retirado') . self::asset('viejo') . self::asset('activo') . self::asset('premium');
        $m = $this->metric($this->analyze($all), 'plugins_abandoned');
        $this->assertSame(35, $m['score']);
        $this->assertSame(['retirado', 'viejo'], array_column($m['details']['plugins'], 'slug'));

        $this->assertSame(100, $this->metric($this->analyze(self::asset('activo') . self::asset('premium')), 'plugins_abandoned')['score']);

        // WPML se vende en su propia página: salir de wordpress.org no es abandono.
        $this->servePlugin('sitepress-multilingual-cms', ['error' => 'closed', 'name' => 'WPML Multilingual CMS', 'closed' => true, 'closed_date' => '2017-11-28', 'reason' => 'unknown'], 404);
        $m = $this->metric($this->analyze(self::asset('sitepress-multilingual-cms') . self::asset('activo')), 'plugins_abandoned');
        $this->assertNull($m['score']);
        $this->assertStringContainsString('WPML', $m['description']);
        // Un plugin de pago no está en wordpress.org: eso no es abandono.
        $this->assertNull($this->findMetric($this->analyze(self::asset('premium')), 'plugins_abandoned'));
    }

    // ─── Tema ───────────────────────────────────────────────────────────

    #[Test]
    public function child_theme_is_the_active_one_and_the_parent_is_compared(): void
    {
        $this->serve('https://sitio.com/wp-content/themes/hello-elementor/style.css', "/*\nTheme Name: Hello Elementor\nVersion: 2.0.0\n*/");
        $this->serve('https://sitio.com/wp-content/themes/mi-hijo/style.css', "/*\nTheme Name: Mi Hijo\nTemplate: hello-elementor\nVersion: 1.0\n*/");
        $this->serveJson(WpExtensions::themeInfoSpec('hello-elementor')['url'], ['version' => '3.4.0']);
        $html = '<link rel="stylesheet" href="/wp-content/themes/hello-elementor/reset.css"><link rel="stylesheet" href="/wp-content/themes/mi-hijo/style.css">';

        $detector = new WordPressDetector(self::HOME, $html, []);
        $m = $this->metric($detector->analyze(), 'wp_theme');
        $this->assertSame(['Mi Hijo', '1.0', true], [$m['details']['themeName'], $m['details']['themeVersion'], $m['details']['childTheme']]);
        $this->assertSame(75, $m['score']);
        $this->assertSame('hello-elementor', $detector->getDetectedThemeInfo()['parent']['slug']);
    }

    // ─── Exposiciones ───────────────────────────────────────────────────

    #[Test]
    public function visible_users_are_one_single_problem(): void
    {
        $this->serveJson('https://sitio.com/wp-json/wp/v2/users', [['id' => 1, 'slug' => 'admin'], ['id' => 2, 'slug' => 'laura']]);
        $this->serve('https://sitio.com/?author=1', '', 301, ['Location' => 'https://sitio.com/author/admin/']);
        $module = $this->analyze(self::THEME_CSS);
        $m = $this->metric($module, 'user_enumeration');
        $this->assertSame(55, $m['score']);
        $this->assertSame(['admin', 'laura'], $m['details']['users']);
        $this->assertNull($this->findMetric($module, 'rest_api_exposed'));
    }

    #[Test]
    public function an_author_link_on_a_normal_page_is_not_user_enumeration(): void
    {
        // Antes bastaba cualquier enlace /author/ en la respuesta a /?author=1.
        $this->serve('https://sitio.com/?author=1', '<html><body class="home blog"><a href="/author/laura/">Laura</a></body></html>');
        $this->assertSame(100, $this->metric($this->analyze(self::THEME_CSS), 'user_enumeration')['score']);

        Fetcher::endScan();
        $this->serve('https://sitio.com/?author=1', '<html><body class="archive author author-laura author-1 custom">x</body></html>');
        $this->assertSame(['laura'], $this->metric($this->analyze(self::THEME_CSS), 'user_enumeration')['details']['users']);
    }

    #[Test]
    public function xmlrpc_is_active_only_if_wordpress_answers(): void
    {
        $this->serve('https://sitio.com/xmlrpc.php', '<html>portada</html>');
        $this->assertSame(100, $this->metric($this->analyze(self::THEME_CSS), 'xmlrpc_active')['score']);
        Fetcher::endScan();
        $this->serve('https://sitio.com/xmlrpc.php', 'XML-RPC server accepts POST requests only.', 405);
        $this->assertSame(75, $this->metric($this->analyze(self::THEME_CSS), 'xmlrpc_active')['score']);

        // El servidor rechaza GET: decide lo que contesta a una orden real.
        $this->serve('https://sitio.com/xmlrpc.php', '405 Not Allowed', 405);
        $this->serve('POST https://sitio.com/xmlrpc.php', '<methodResponse><string>wp.getUsersBlogs</string></methodResponse>');
        $this->assertSame(75, $this->metric($this->analyze(self::THEME_CSS), 'xmlrpc_active')['score']);
        $this->serve('POST https://sitio.com/xmlrpc.php', '<methodResponse><string>pingback.ping</string></methodResponse>');
        $this->assertSame(100, $this->metric($this->analyze(self::THEME_CSS), 'xmlrpc_active')['score']);
    }

    #[Test]
    public function a_rate_limited_answer_does_not_prove_that_the_site_is_protected(): void
    {
        $this->serve('~^https://sitio\.com/(?!$)~', 'Too Many Requests', 429);
        $module = $this->analyze(self::THEME_CSS);
        foreach (['xmlrpc_active', 'user_enumeration', 'sensitive_files'] as $id) {
            $this->assertNull($this->metric($module, $id)['score'], $id);
        }
    }

    #[Test]
    public function real_php_errors_are_detected_and_examples_are_not(): void
    {
        $warning = "<br />\n<b>Warning</b>:  Undefined variable \$x in <b>/home/u/public_html/wp-content/themes/a/header.php</b> on line <b>12</b><br />";
        $this->assertSame(45, $this->metric($this->analyze(self::THEME_CSS . $warning), 'debug_mode')['score']);
        $fatal = "<br />\n<b>Fatal error</b>:  Uncaught Error: Call to undefined function x() in /home/u/a.php:3\nStack trace:\n#0 {main}\n  thrown in <b>/home/u/a.php</b> on line <b>3</b><br />";
        $this->assertSame(20, $this->metric($this->analyze(self::THEME_CSS . $fatal), 'debug_mode')['score']);

        $tutorial = "<p>Warning: revisa tu copia.</p><pre><b>Warning</b>: algo in <b>/var/www/x.php</b> on line <b>3</b></pre><p>Notice: cerrado en festivos</p>";
        $this->assertSame(100, $this->metric($this->analyze(self::THEME_CSS . $tutorial), 'debug_mode')['score']);
    }

    public static function sensitiveFiles(): array
    {
        return [
            'copia que deja nano' => ['/wp-config.php.save', "<?php\ndefine( 'DB_NAME', 'x' );", 0],
            'copia que deja vim' => ['/.wp-config.php.swp', "b0VIM 8.1\0\0", 0],
            'backup enorme' => ['/backup.zip', "PK\x03\x04" . str_repeat('x', 9000), 0],
            'copia con el nombre del dominio' => ['/sitio.com.sql', "-- MySQL dump 10.13\n", 0],
            'registro con avisos' => ['/wp-content/debug.log', "[01-Dec-2026 10:00:00 UTC] PHP Warning:  algo in /home/u/x.php on line 3\n", 40],
            'portada en vez del archivo' => ['/wp-config.php.bak', "<!DOCTYPE html><html><body>define('DB_NAME') explicado</body></html>", 100],
            '.env que no lo es' => ['/.env', 'No encontrado', 100],
        ];
    }

    #[Test]
    #[DataProvider('sensitiveFiles')]
    public function sensitive_files_are_judged_by_their_content(string $path, string $body, int $score): void
    {
        $this->serve("https://sitio.com$path", $body);
        $m = $this->metric($this->analyze(self::THEME_CSS), 'sensitive_files');
        $this->assertSame($score, $m['score']);
        $this->assertSame($score === 100 ? [] : [$path], $m['details']['files']);
    }

    #[Test]
    public function checks_use_the_wordpress_folder_and_not_the_typed_page(): void
    {
        $this->serve('https://sitio.com/xmlrpc.php', 'XML-RPC server accepts POST requests only.', 405);
        $module = $this->analyze(self::THEME_CSS, 'https://sitio.com/blog/un-articulo');
        $this->assertSame(75, $this->metric($module, 'xmlrpc_active')['score']);
    }
}
