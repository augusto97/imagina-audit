<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Módulo móvil y direcciones de los recursos de la página. */
final class MobileAnalyzerTest extends ScanTestCase
{
    private const VIEWPORT = '<meta name="viewport" content="width=device-width, initial-scale=1">';

    private function analyze(string $head, ?int $score = null): array
    {
        return (new MobileAnalyzer("<html><head>$head</head><body></body></html>", $score, 'https://sitio.com/blog/'))->analyze();
    }

    public static function viewports(): array
    {
        return [
            ['width=device-width, initial-scale=1', 100],
            ['initial-scale=1.0', 100],
            ['width=device-width, initial-scale=1, maximum-scale=5', 100],
            ['width=device-width, initial-scale=1, user-scalable=no', 79],
            ['width=1024', 35],
            ['minimal-ui', 55],
        ];
    }

    #[Test]
    #[DataProvider('viewports')]
    public function viewport_is_read_by_its_rules(string $content, int $score): void
    {
        $this->assertSame($score, $this->metric($this->analyze("<meta name=\"viewport\" content=\"$content\">"), 'viewport')['score']);
    }

    #[Test]
    public function a_page_without_viewport_is_critical(): void
    {
        $this->assertSame(20, $this->metric($this->analyze(''), 'viewport')['score']);
    }

    #[Test]
    public function mobile_speed_is_context_and_is_never_invented(): void
    {
        $this->assertNull($this->findMetric($this->analyze(self::VIEWPORT), 'mobile_speed'));
        $metric = $this->metric($this->analyze(self::VIEWPORT, 35), 'mobile_speed');
        $this->assertSame([null, 35], [$metric['score'], $metric['value']]);
    }

    #[Test]
    public function responsive_rules_are_read_from_the_real_stylesheets(): void
    {
        $this->serve('https://sitio.com/css/a.css?v=1', 'body{color:red}@media (max-width:768px){body{color:blue}}');
        $this->assertSame(100, $this->metric($this->analyze(self::VIEWPORT . '<link rel="stylesheet" href="/css/a.css?v=1">'), 'responsive')['score']);

        $this->serve('https://sitio.com/css/a.css?v=1', '@media print{body{color:red}}');
        $this->assertSame(55, $this->metric($this->analyze(self::VIEWPORT . '<link rel="stylesheet" href="/css/a.css?v=1">'), 'responsive')['score']);
    }

    #[Test]
    public function an_unreadable_stylesheet_is_not_proof_of_a_rigid_design(): void
    {
        $this->serve('https://sitio.com/a.css', '', 403);
        $this->assertNull($this->metric($this->analyze(self::VIEWPORT . '<link rel="stylesheet" href="/a.css">'), 'responsive')['score']);
    }

    public static function paths(): array
    {
        return [
            ['img/a.png', 'https://sitio.com/blog/img/a.png'],
            ['../a.png?x=../y', 'https://sitio.com/a.png?x=../y'],
            ['/a b.png', 'https://sitio.com/a%20b.png'],
            ['//cdn.com/a.js', 'https://cdn.com/a.js'],
            ['HTTPS://cdn.com/ñ.png#x', 'HTTPS://cdn.com/%C3%B1.png'],
            ['data:image/png;base64,AA', null],
            ['#icono', null],
        ];
    }

    #[Test]
    #[DataProvider('paths')]
    public function relative_paths_are_resolved_like_a_browser(string $path, ?string $expected): void
    {
        $this->assertSame($expected, PageResources::absolute('https://sitio.com/blog/entrada', $path));
    }
}
