<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Lo que comparten los analizadores con el resto de la aplicación: el catálogo
 * de métricas, los textos en los dos idiomas y la versión mínima de PHP.
 */
final class AnalyzerContractTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** Textos de los analizadores → módulos que los usan. */
    private const BUNDLES = ['wordpress', 'security', 'performance', 'seo', 'mobile', 'infrastructure', 'conversion', 'page_health', 'wp_snapshot', 'tech', 'scan'];

    /** Archivos propios del escaneo. */
    private static function sources(): array
    {
        $files = glob(self::ROOT . '/analyzers/*.php');
        foreach (['Fetcher', 'HtmlParser', 'TechDetector', 'PageSpeed', 'VulnerabilityUpdater'] as $class) {
            $files[] = self::ROOT . "/lib/$class.php";
        }
        $sources = [];
        foreach (array_filter($files, 'is_file') as $file) $sources[basename($file, '.php')] = (string) file_get_contents($file);
        return $sources;
    }

    private static function bundle(string $lang, string $name): array
    {
        $file = self::ROOT . "/locales/$lang/$name.php";
        return is_file($file) ? require $file : [];
    }

    private static function moduleOf(string $class): ?string
    {
        $prefixes = [
            'WpSnapshot' => 'wp_internal', 'Seo' => 'seo', 'Security' => 'security', 'Performance' => 'performance', 'Mobile' => 'mobile',
            'Infrastructure' => 'infrastructure', 'Conversion' => 'conversion', 'PageHealth' => 'page_health', 'WordPressDetector' => 'wordpress', 'WpExposure' => 'wordpress',
        ];
        foreach ($prefixes as $prefix => $module) {
            if (str_starts_with($class, $prefix)) return $module;
        }
        return null;
    }

    #[Test]
    public function the_metrics_catalog_lists_exactly_what_the_analyzers_emit(): void
    {
        $emitted = [];
        foreach (self::sources() as $class => $code) {
            preg_match_all("/(?:Scoring::createMetric|->(?!sslMetric)\w*[mM]etric|->tool|->suggestion|->leftovers)\(\s*'([a-z][a-z0-9_]+)'/", $code, $m);
            if (!$m[1]) continue;
            $module = self::moduleOf($class);
            $this->assertNotNull($module, "$class emite métricas y no tiene módulo");
            $emitted[$module] = array_merge($emitted[$module] ?? [], $m[1]);
        }
        $catalog = json_decode((string) file_get_contents(self::ROOT . '/data/metrics-catalog.json'), true)['modules'];
        $listed = array_map('array_keys', $catalog);

        $clean = function (array $modules): array {
            $modules = array_map(function ($ids) {
                $ids = array_values(array_unique($ids));
                sort($ids);
                return $ids;
            }, $modules);
            ksort($modules);
            return $modules;
        };
        $this->assertSame($clean($emitted), $clean($listed));
        foreach ($catalog as $metrics) {
            foreach ($metrics as $id => $key) {
                [$bundle, $group] = explode('.', $key, 2);
                foreach (['es', 'en'] as $lang) $this->assertArrayHasKey("$group.name", self::bundle($lang, $bundle), "$id: $lang/$key");
            }
        }
    }

    #[Test]
    public function texts_exist_in_both_languages_with_the_same_placeholders(): void
    {
        $placeholders = function (string $text): array {
            preg_match_all('/\{\{(\w+)\}\}/', $text, $m);
            $names = array_unique($m[1]);
            sort($names);
            return $names;
        };
        foreach (self::BUNDLES as $name) {
            $es = self::bundle('es', $name);
            $en = self::bundle('en', $name);
            $this->assertNotEmpty($es, $name);
            $this->assertSame([], array_merge(array_diff(array_keys($es), array_keys($en)), array_diff(array_keys($en), array_keys($es))), "Claves distintas en $name");
            foreach ($es as $key => $text) {
                $this->assertSame($placeholders($text), $placeholders($en[$key]), "$name.$key");
            }
        }
    }

    #[Test]
    public function every_text_that_is_used_exists(): void
    {
        foreach (self::sources() as $class => $code) {
            preg_match_all("/Translator::t\(\s*'([a-z_]+)\.([\w.]+)'\s*[,)]/", $code, $m, PREG_SET_ORDER);
            foreach ($m as [, $bundle, $key]) {
                $this->assertArrayHasKey($key, self::bundle('es', $bundle), "$class usa $bundle.$key");
            }
        }
    }

    /** El hosting compartido puede tener PHP 8.0: nada de sintaxis posterior. */
    #[Test]
    public function the_scan_runs_on_php_8_0(): void
    {
        $newer = [
            'readonly' => '/\breadonly\s+(?:class|public|private|protected|\??[A-Za-z]+\s+\$)/',
            'enum' => '/^\s*(?:final\s+)?enum\s+\w+/m',
            'callable de primera clase' => '/\w\(\.\.\.\)/',
            'new en valores por defecto' => '/function\s+\w+\([^)]*=\s*new\s/',
            'tipo never' => '/\)\s*:\s*never\b/',
            'constante final' => '/\bfinal\s+(?:public|protected)?\s*const\b/',
            'constante con tipo' => '/\bconst\s+\??(?:string|int|array|float|bool)\s+\w+\s*=/',
            'atributo Override' => '/#\[\\\\?Override\]/',
            'funciones nuevas' => '/\b(?:array_is_list|array_find|array_any|array_all|json_validate|mb_trim|str_increment|fsync)\s*\(/',
            'octal 0o' => '/\b0o[0-7]+\b/',
        ];
        foreach (self::sources() as $class => $code) {
            foreach ($newer as $feature => $pattern) {
                $this->assertDoesNotMatchRegularExpression($pattern, $code, "$class: $feature");
            }
        }
    }
}
