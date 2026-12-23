<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Análisis interno: solo es problema lo que de verdad daña al sitio. */
final class WpSnapshotAnalyzerTest extends ScanTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->serveJson(WpCoreVersion::spec()['url'], ['offers' => [['version' => '7.2'], ['version' => '7.1.4'], ['version' => '7.0.6']]]);
    }

    /** Sitio sano con los valores de fábrica de WordPress. */
    private static function healthy(): array
    {
        return [
            'site_name' => 'Hotel Azul', 'site_url' => 'https://hotel.com',
            'sections' => array_map(fn($data) => ['data' => $data], [
                'environment' => [
                    'wp_version' => '7.2', 'php_version' => '8.4.3', 'php_memory_limit' => '256M', 'wp_memory_limit' => '40M', 'php_max_execution' => 30,
                    'php_extensions' => ['curl' => true, 'gd' => true, 'mbstring' => true, 'openssl' => true, 'xml' => true, 'zip' => true, 'intl' => false, 'imagick' => false, 'fileinfo' => true],
                    'db_version' => '10.11.14-MariaDB-0ubuntu0.24.04.1', 'db_type' => 'MariaDB', 'php_max_upload' => '64M', 'php_post_max_size' => '64M', 'wp_debug' => false,
                ],
                'performance' => ['object_cache_active' => false, 'page_cache_likely' => false, 'opcache_enabled' => true, 'image_editor' => 'WP_Image_Editor_GD', 'permalink_structure' => '/%postname%/'],
                'security' => ['checks' => ['db_prefix' => ['value' => false], 'file_editing' => ['value' => false], 'ssl' => ['value' => false], 'xmlrpc' => ['value' => false], 'auto_updates_core' => ['value' => false], 'app_passwords' => ['value' => true]]],
                'plugins' => ['total_plugins' => 32, 'plugins' => array_map(fn($i) => ['file' => "p$i/p$i.php", 'name' => "Plugin $i", 'version' => '1.0', 'is_active' => true], range(1, 32))],
                'themes' => ['total_themes' => 2, 'active_theme' => ['name' => 'Astra', 'version' => '4.0'], 'installed' => [['name' => 'Astra', 'is_active' => true], ['name' => 'Twenty Twenty-Six']]],
                'database' => ['total_db_size' => 3 * 1024 ** 3, 'total_db_size_human' => '3 GB', 'autoload_size' => 500 * 1024, 'autoloaded_options' => 900, 'revisions_count' => 9000, 'transients_count' => 9000, 'orphaned_postmeta' => 9000, 'tables' => [['name' => 'wp_posts', 'engine' => 'InnoDB']]],
                'users' => ['total_users' => 40, 'roles' => [['slug' => 'administrator', 'user_count' => 3]]],
                'cron' => ['total_events' => 30, 'overdue_count' => 2],
                'media' => ['total_attachments' => 9000, 'upload_dir_size' => 20 * 1024 ** 3],
                'rest_api' => ['total_routes' => 2000],
                'post_types' => ['total_post_types' => 20, 'custom_count' => 9],
            ]),
        ];
    }

    private function analyzeWith(string $section = '', array $changes = []): array
    {
        $snapshot = self::healthy();
        if ($section !== '') $snapshot['sections'][$section]['data'] = array_replace_recursive($snapshot['sections'][$section]['data'], $changes);
        return (new WpSnapshotAnalyzer($snapshot))->analyze();
    }

    #[Test]
    public function factory_settings_and_a_large_site_are_not_problems(): void
    {
        $module = $this->analyzeWith();
        $this->assertSame(100, $module['score']);
        foreach ($module['metrics'] as $metric) {
            $this->assertContains($metric['score'], [100, null], $metric['id']);
        }
        // Valores que antes restaban y son opcionales o inofensivos.
        foreach (['db_prefix_status', 'image_editor', 'object_cache', 'page_cache', 'plugin_overload', 'plugins_auto_update', 'rest_api_routes', 'db_size', 'media_library', 'file_editing', 'core_auto_updates'] as $id) {
            $this->assertNull($this->metric($module, $id)['score'], $id);
        }
        $this->assertSame('', $this->metric($module, 'db_prefix_status')['recommendation']);
    }

    public static function realProblems(): array
    {
        return [
            'PHP sin soporte' => ['environment', ['php_version' => '7.4.33'], 'env_php', 40],
            'PHP que Ubuntu sigue corrigiendo' => ['environment', ['php_version' => '8.1.2-1ubuntu2.14'], 'env_php', 100],
            'poca memoria' => ['environment', ['php_memory_limit' => '64M'], 'env_php', 75],
            'memoria sin límite' => ['environment', ['php_memory_limit' => '-1'], 'env_php', 100],
            'WordPress sube la memoria' => ['environment', ['php_memory_limit' => '64M', 'wp_memory_limit' => '512M'], 'env_php', 100],
            'falta una extensión' => ['environment', ['php_extensions' => ['zip' => false]], 'env_php', 65],
            'MariaDB antigua' => ['environment', ['db_version' => '5.5.5-10.2.44-MariaDB'], 'env_database', 55],
            'MariaDB nueva con prefijo' => ['environment', ['db_version' => '5.5.5-10.11.6-MariaDB'], 'env_database', 100],
            'MySQL 5.7' => ['environment', ['db_version' => '5.7.44', 'db_type' => 'MySQL'], 'env_database', 72],
            'subida limitada por post_max_size' => ['environment', ['php_post_max_size' => '2M'], 'env_upload', 65],
            'WordPress sin parches' => ['environment', ['wp_version' => '7.0.1'], 'wp_version_internal', 60],
            'WordPress anterior con parches' => ['environment', ['wp_version' => '7.1.4'], 'wp_version_internal', 80],
            'errores a la vista' => ['environment', ['wp_debug' => true, 'wp_debug_display' => true], 'wp_debug', 55],
            'enlaces simples' => ['performance', ['permalink_structure' => ''], 'permalinks', 65],
            'sin OPcache' => ['performance', ['opcache_enabled' => false], 'opcache', 60],
            'autoload pesado' => ['database', ['autoload_size' => 3 * 1024 ** 2], 'db_autoload', 60],
            'tablas MyISAM' => ['database', ['tables' => [['engine' => 'MyISAM']]], 'db_engine', 78],
            'muchos administradores' => ['users', ['roles' => [['user_count' => 7]]], 'users_roles', 75],
            'tareas atrasadas' => ['cron', ['overdue_count' => 25], 'cron_status', 58],
            'plugin con cambio mayor' => ['plugins', ['plugins' => [['has_update' => true, 'update_version' => '2.0']]], 'plugins_outdated', 85],
            'tema desactualizado' => ['themes', ['active_theme' => ['has_update' => true]], 'theme_active', 75],
        ];
    }

    #[Test]
    #[DataProvider('realProblems')]
    public function real_problems_are_scored(string $section, array $changes, string $id, int $score): void
    {
        $module = $this->analyzeWith($section, $changes);
        $metric = $this->metric($module, $id);
        $this->assertSame($score, $metric['score']);
        $this->assertSame($score < 100, $metric['recommendation'] !== '');
        foreach ($module['metrics'] as $m) {
            foreach (['name', 'displayValue', 'description', 'imaginaSolution'] as $field) {
                $this->assertNotSame('', trim($m[$field]), "{$m['id']}.$field");
                $this->assertStringNotContainsString('{{', $m[$field], "{$m['id']}.$field");
            }
        }
    }

    #[Test]
    public function a_section_that_is_missing_is_not_a_failure(): void
    {
        $module = (new WpSnapshotAnalyzer(['sections' => ['environment' => ['data' => ['wp_version' => '7.2']]]]))->analyze();
        $this->assertSame(['wp_version_internal', 'env_php'], array_column($module['metrics'], 'id'));
        $this->assertNull($this->metric($module, 'env_php')['score']);

        $this->serve(WpCoreVersion::spec()['url'], '', 503);
        $empty = (new WpSnapshotAnalyzer(['sections' => []]))->analyze();
        $this->assertStringNotContainsString('{{', $empty['summary']);
        $unknown = (new WpSnapshotAnalyzer(self::healthy()))->analyze();
        $this->assertNull($this->metric($unknown, 'wp_version_internal')['score']);
    }

    #[Test]
    public function an_http_site_address_is_critical_and_a_proxy_is_not(): void
    {
        $this->assertSame(100, $this->metric($this->analyzeWith(), 'ssl_internal')['score']);
        $snapshot = ['site_url' => 'http://hotel.com'] + self::healthy();
        $this->assertSame(40, $this->metric((new WpSnapshotAnalyzer($snapshot))->analyze(), 'ssl_internal')['score']);
    }
}
