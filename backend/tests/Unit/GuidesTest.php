<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/BackupFixtures.php';

/** Guías de solución: las que trae la app y las que reescribe el admin. */
final class GuidesTest extends TestCase
{
    private string $work;

    protected function setUp(): void
    {
        $this->work = sys_get_temp_dir() . '/gd-' . bin2hex(random_bytes(4));
        mkdir($this->work);
        putenv('DB_DRIVER=sqlite');
        putenv("DB_SQLITE_PATH={$this->work}/audit.db");
        Database::reset();
        Translator::reset();
        Database::getInstance()->initSchema();
    }

    protected function tearDown(): void
    {
        Database::reset();
        Translator::reset();
        putenv('DB_DRIVER');
        putenv('DB_SQLITE_PATH');
        BackupFixtures::removeDir($this->work);
    }

    #[Test]
    public function the_two_languages_have_the_same_guides_and_structure(): void
    {
        $es = Guides::all('es');
        $en = Guides::all('en');
        $this->assertSame(array_keys($es), array_keys($en));
        $this->assertGreaterThan(75, count($es));
        foreach ($es as $id => $guide) {
            $this->assertSame($guide['metrics'], $en[$id]['metrics'], $id);
            $this->assertStringStartsWith('**Por qué importa.** ', $guide['body'], $id);
            $this->assertStringStartsWith('**Why it matters.** ', $en[$id]['body'], $id);
            $this->assertStringContainsString("\n**Comprueba:** ", $guide['body'], $id);
            $this->assertStringContainsString("\n**Check:** ", $en[$id]['body'], $id);
            foreach (['/^\d+\. /m', '/^```/m', '/<https/'] as $pattern) {
                $this->assertSame(preg_match_all($pattern, $guide['body']), preg_match_all($pattern, $en[$id]['body']), "$id $pattern");
            }
            // Los pasos van seguidos y los bloques de código se cierran.
            preg_match_all('/^(\d+)\. /m', $guide['body'], $steps);
            $this->assertSame(range(1, count($steps[1])), array_map('intval', $steps[1]), $id);
            $this->assertSame(0, preg_match_all('/^```/m', $guide['body']) % 2, $id);
        }
    }

    #[Test]
    public function every_check_that_can_fail_has_exactly_one_guide(): void
    {
        $covered = array_merge(...array_values(array_map(fn($g) => $g['metrics'], Guides::all('es'))));
        $this->assertSame($covered, array_values(array_unique($covered)), 'una comprobación en dos guías');

        $catalog = array_merge(...array_values(array_map(fn($m) => array_column($m['metrics'], 'id'), MetricCatalog::all())));
        $this->assertSame([], array_diff($covered, $catalog), 'guías de comprobaciones que ya no existen');

        // Solo informan: no hay nada que arreglar.
        $informative = ['chat', 'custom_post_types', 'db_prefix_status', 'email_marketing', 'facebook_pixel', 'google_ads', 'hosting', 'keyword_density',
            'link_stats', 'mu_plugins_dropins', 'push_notifications', 'rest_api_routes', 'rss_feeds', 'serp_preview', 'server', 'social_media', 'wp_detected'];
        $this->assertEqualsCanonicalizing($informative, array_values(array_unique(array_diff($catalog, $covered))));
    }

    #[Test]
    public function an_edited_guide_wins_and_can_be_restored(): void
    {
        $original = Guides::all('es')['spf']['body'];
        $this->assertTrue(Guides::save('spf', 'es', "Texto propio\r\nde dos líneas"));
        $spf = Guides::all('es')['spf'];
        $this->assertSame("Texto propio\nde dos líneas", $spf['body']);
        $this->assertTrue($spf['custom']);
        $this->assertSame($original, $spf['original']);
        $this->assertFalse(Guides::all('en')['spf']['custom'], 'solo cambia su idioma');

        Guides::save('spf', 'es', $original);
        $this->assertFalse(Guides::all('es')['spf']['custom'], 'igual a la original deja de ser propia');
        Guides::save('spf', 'es', 'otra');
        Guides::reset('spf', 'es');
        $this->assertSame($original, Guides::all('es')['spf']['body']);
        $this->assertFalse(Guides::save('no_existe', 'es', 'x'));
    }

    #[Test]
    public function an_empty_guide_is_not_shown_in_the_report(): void
    {
        $this->assertSame('wp_plugins', Guides::forReport('es')['metrics']['plugins_outdated']);
        Guides::save('wp_plugins', 'es', '  ');
        $report = Guides::forReport('es');
        $this->assertArrayNotHasKey('wp_plugins', $report['guides']);
        $this->assertArrayNotHasKey('plugins_outdated', $report['metrics']);
    }

    #[Test]
    public function a_language_without_guides_uses_the_base_ones(): void
    {
        $this->assertSame(Guides::all('en')['spf']['body'], Guides::all('pt')['spf']['body']);
        $this->assertSame(Guides::all('en')['spf']['body'], Guides::all('../../x')['spf']['body']);
    }
}
