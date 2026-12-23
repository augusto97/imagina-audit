<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\DataProvider;

final class ScoringTest extends TestCase
{
    public static function levelThresholds(): array
    {
        // score, expected level (umbrales por defecto: ex=92, g=80, w=50 — config/defaults.php)
        return [
            'excellent boundary' => [92, 'excellent'],
            'just excellent'     => [95, 'excellent'],
            'just below excel.'  => [91, 'good'],
            'good boundary'      => [80, 'good'],
            'upper good'         => [89, 'good'],
            'warning boundary'   => [50, 'warning'],
            'upper warning'      => [79, 'warning'],
            'just below warning' => [49, 'critical'],
            'zero'               => [0, 'critical'],
            'hundred'            => [100, 'excellent'],
        ];
    }

    #[Test]
    #[DataProvider('levelThresholds')]
    public function get_level_maps_score_to_expected_bucket(int $score, string $expected): void
    {
        $this->assertSame($expected, Scoring::getLevel($score));
    }

    #[Test]
    public function clamp_respects_0_to_100_range(): void
    {
        $this->assertSame(0, Scoring::clamp(-50));
        $this->assertSame(100, Scoring::clamp(150));
        $this->assertSame(42, Scoring::clamp(42));
    }

    #[Test]
    public function global_score_is_weighted_average(): void
    {
        $modules = [
            ['score' => 80, 'weight' => 0.5],
            ['score' => 60, 'weight' => 0.5],
        ];

        $this->assertSame(70, Scoring::calculateGlobalScore($modules));
    }

    #[Test]
    public function global_score_skips_null_modules(): void
    {
        $modules = [
            ['score' => 80, 'weight' => 0.3],
            ['score' => null, 'weight' => 0.5], // analyzer que falló
            ['score' => 60, 'weight' => 0.2],
        ];
        // Debe ignorar el null y normalizar sobre los pesos restantes
        // (80*0.3 + 60*0.2) / (0.3+0.2) = 36/0.5 = 72
        $this->assertSame(72, Scoring::calculateGlobalScore($modules));
    }

    #[Test]
    public function global_score_returns_zero_when_no_valid_modules(): void
    {
        $this->assertSame(0, Scoring::calculateGlobalScore([]));
        $this->assertSame(0, Scoring::calculateGlobalScore([
            ['score' => null, 'weight' => 0.5],
        ]));
    }

    private static function metric(string $id, ?int $score, array $extra = []): array
    {
        return $extra + [
            'id' => $id, 'name' => $id, 'value' => $score, 'displayValue' => (string) $score, 'score' => $score,
            'level' => 'info', 'description' => "desc $id", 'recommendation' => '', 'imaginaSolution' => "sol $id",
        ];
    }

    private static function audit(array $modules): array
    {
        $out = [];
        foreach ($modules as $id => $metrics) {
            $out[] = ['id' => $id, 'name' => $id, 'score' => 1, 'level' => 'x', 'weight' => 0.5,
                      'metrics' => $metrics, 'summary' => "Tu sitio tiene una puntuación de 12/100."];
        }
        return ['modules' => $out];
    }

    #[Test]
    public function module_without_problems_is_100_and_each_problem_subtracts(): void
    {
        $ok = [self::metric('a', 100), self::metric('b', 100)];
        $this->assertSame(100, Scoring::calculateModuleScore($ok));
        $one = Scoring::calculateModuleScore([self::metric('a', 0), self::metric('b', 100)]);
        $two = Scoring::calculateModuleScore([self::metric('a', 0), self::metric('b', 0)]);
        $this->assertLessThan(100, $one);
        $this->assertLessThan($one, $two);
        $this->assertGreaterThan(0, $two);
    }

    #[Test]
    public function heavier_metrics_subtract_more(): void
    {
        $m = [self::metric('ssl', 0), self::metric('other', 100)];
        $this->assertLessThan(
            Scoring::calculateModuleScore($m, ['ssl' => 1]),
            Scoring::calculateModuleScore($m, ['ssl' => 3])
        );
    }

    #[Test]
    public function fixing_any_problem_never_lowers_the_score_and_criticals_always_raise_it(): void
    {
        // Sitio lleno de problemas: antes los topes hacían que arreglar 10 de
        // 17 críticos subiera la nota 3 puntos.
        $modules = [
            'security' => ['ssl_valid' => 20, 'security_headers' => 0, 'dmarc' => 40, 'spf' => 30],
            'seo' => ['title' => 0, 'meta_description' => 0, 'h1' => 0, 'sitemap' => 30],
            'page_health' => ['mixed_content' => 10, 'html_errors' => 60],
        ];
        $build = fn(array $mods) => Scoring::finalize(self::audit(array_map(
            fn($ms) => array_map(fn($id) => self::metric($id, $ms[$id]), array_keys($ms)), $mods
        )))['globalScore'];

        $score = $first = $build($modules);
        foreach ($modules as $mid => $metrics) {
            foreach ($metrics as $id => $value) {
                $modules[$mid][$id] = 100;
                $next = $build($modules);
                $this->assertGreaterThan($score, $next, "arreglar $mid.$id debe subir la nota");
                $score = $next;
            }
        }
        $this->assertSame(100, $score);
        $this->assertLessThan(50, $first);
    }

    #[Test]
    public function performance_starts_from_pagespeed_and_has_no_score_without_it(): void
    {
        $own = [self::metric('ttfb', 100), self::metric('compression', 100)];
        $this->assertNull(Scoring::calculateModuleScore(
            array_merge([self::metric('pagespeed_mobile', null)], $own), [], 'performance'
        ));
        $score = Scoring::calculateModuleScore(
            array_merge([self::metric('pagespeed_mobile', 40), self::metric('pagespeed_desktop', 90), self::metric('lcp', 5)], $own),
            [], 'performance'
        );
        $this->assertSame(55, $score); // 40·0,7 + 90·0,3; el LCP ya está dentro de esa nota
    }

    #[Test]
    public function metrics_without_score_do_not_count(): void
    {
        $this->assertNull(Scoring::calculateModuleScore([self::metric('a', null)]));
        $r = Scoring::finalize(self::audit(['seo' => [self::metric('a', null), self::metric('b', 100)], 'mobile' => [self::metric('x', null)]]));
        $this->assertSame(100, $r['globalScore']);
        $this->assertSame(['critical' => 0, 'warning' => 0, 'good' => 1], $r['totalIssues']);
        $this->assertNull($r['modules'][1]['score']);
        $this->assertSame('unknown', $r['modules'][1]['level']);
        $this->assertStringNotContainsString('/100', $r['modules'][1]['summary']);
    }

    #[Test]
    public function finalize_is_idempotent_and_keeps_levels_summary_and_score_in_agreement(): void
    {
        $audit = self::audit(['security' => [self::metric('ssl_valid', 10, ['level' => 'good']), self::metric('spf', 95)]]);
        $r = Scoring::finalize($audit);
        $m = $r['modules'][0];
        $this->assertSame('critical', $m['metrics'][0]['level']); // el nivel guardado estaba mal
        $this->assertSame('excellent', $m['metrics'][1]['level']);
        $this->assertStringContainsString($m['score'] . '/100', $m['summary']);
        $this->assertSame($r, Scoring::finalize($r));
        $this->assertSame($r, Scoring::recalculate($r));
    }

    #[Test]
    public function disabled_metrics_and_modules_become_informative(): void
    {
        $audit = self::audit(['security' => [self::metric('dnssec', 0), self::metric('spf', 100)], 'seo' => [self::metric('h1', 0)]]);
        $r = Scoring::withConfig(
            ['scoring_disabled_metrics' => ['security.dnssec'], 'scoring_disabled_modules' => ['seo']],
            fn() => Scoring::finalize($audit)
        );
        $this->assertSame(100, $r['globalScore']);
        $this->assertSame(0, $r['totalIssues']['critical']);
        $this->assertSame([], $r['solutionMap']);
        $this->assertSame('info', $r['modules'][0]['metrics'][0]['level']);
        // Y al volver a activarla recupera su nivel: la nota original no se pierde.
        $this->assertSame('critical', Scoring::finalize($r)['modules'][0]['metrics'][0]['level']);
    }

    #[Test]
    public function internal_analysis_does_not_change_the_public_score(): void
    {
        $public = Scoring::finalize(self::audit(['seo' => [self::metric('h1', 100)]]));
        $withInternal = Scoring::finalize(self::audit(['seo' => [self::metric('h1', 100)], 'wp_internal' => [self::metric('z', 0)]]));
        $this->assertSame($public['globalScore'], $withInternal['globalScore']);
        $this->assertSame($public['totalIssues'], $withInternal['totalIssues']);
        $this->assertLessThan(100, $withInternal['modules'][1]['score']);
    }

    #[Test]
    public function strictness_orders_scores(): void
    {
        $m = [self::metric('a', 20), self::metric('b', 60)];
        $by = fn(string $s) => Scoring::withConfig(['scoring_strictness' => $s], fn() => Scoring::calculateModuleScore($m));
        $this->assertGreaterThan($by('normal'), $by('soft'));
        $this->assertGreaterThan($by('strict'), $by('normal'));
    }

    #[Test]
    public function revision_changes_with_the_configuration(): void
    {
        $a = Scoring::revision();
        $this->assertSame($a, Scoring::revision());
        $this->assertNotSame($a, Scoring::withConfig(['threshold_good' => 75], fn() => Scoring::revision()));
    }

    #[Test]
    public function admin_metric_weights_are_merged_over_the_defaults(): void
    {
        $cfg = Scoring::mergeConfig(
            ['scoring_metric_weights' => ['a.x' => 3.0, 'a.y' => 2.0]],
            ['scoring_metric_weights' => '{"a.x":1}']
        );
        $this->assertEquals(['a.x' => 1, 'a.y' => 2.0], $cfg['scoring_metric_weights']);
    }

    #[Test]
    public function economic_impact_needs_a_real_measurement(): void
    {
        $none = Scoring::calculateEconomicImpact([['id' => 'performance', 'metrics' => []]]);
        $this->assertFalse($none['measured']);
        $this->assertSame(0, $none['estimatedMonthlyLoss']);

        $r = Scoring::withConfig(
            ['impact_monthly_visits' => 10000, 'impact_conversion_rate' => 1, 'impact_avg_ticket' => 100],
            fn() => Scoring::calculateEconomicImpact([['id' => 'performance', 'metrics' => [self::metric('lcp', 20, ['value' => 4500])]]])
        );
        $this->assertTrue($r['measured']);
        $this->assertEquals(14, $r['lossPercent']); // (4,5 − 2,5) × 7
        $this->assertSame(1400, $r['estimatedMonthlyLoss']); // 100 ventas × 14 % × 100
    }

    #[Test]
    public function plan_comes_from_the_configured_plans(): void
    {
        $plans = [['name' => 'Esencial'], ['name' => 'Total']];
        $this->assertSame('Esencial', Scoring::planFor('security', $plans));
        $this->assertSame('Total', Scoring::planFor('seo', $plans));
        $plans[0]['modules'] = ['seo'];
        $this->assertSame('Esencial', Scoring::planFor('seo', $plans));
        $this->assertSame('', Scoring::planFor('mobile', $plans));
        $this->assertSame('', Scoring::planFor('seo', []));
    }

    #[Test]
    public function count_issues_groups_by_level(): void
    {
        $modules = [
            ['metrics' => [
                ['level' => 'critical'],
                ['level' => 'critical'],
                ['level' => 'warning'],
                ['level' => 'good'],
                ['level' => 'excellent'],
                ['level' => 'info'],
            ]],
        ];

        $this->assertSame(
            ['critical' => 2, 'warning' => 1, 'good' => 2],
            Scoring::countIssues($modules)
        );
    }

    #[Test]
    public function solution_map_lists_only_problems_with_the_worst_first(): void
    {
        $r = Scoring::finalize(self::audit([
            'seo' => [self::metric('title', 60), self::metric('h1', 100)],
            'security' => [self::metric('ssl_valid', 0), self::metric('spf', 30)],
        ]));
        $this->assertSame(['ssl_valid', 'spf', 'title'], array_column($r['solutionMap'], 'metricId'));
        $this->assertArrayNotHasKey('_impact', $r['solutionMap'][0]);
    }

    #[Test]
    public function create_metric_clamps_score_and_derives_level(): void
    {
        $m = Scoring::createMetric('id', 'Name', 'val', 'disp', 150, 'd', 'r', 's');
        $this->assertSame(100, $m['score']);
        $this->assertSame('excellent', $m['level']);

        $m2 = Scoring::createMetric('id', 'Name', 'val', 'disp', null, 'd', 'r', 's');
        $this->assertNull($m2['score']);
        $this->assertSame('info', $m2['level']);
    }

    /** Un listado sin esto enseña la nota vieja mientras el informe enseña la nueva. */
    #[Test]
    public function every_list_brings_stored_scores_up_to_date(): void
    {
        $api = dirname(__DIR__, 2) . '/api';
        foreach (['admin/dashboard', 'admin/leads', 'admin/export-leads', 'admin/projects', 'user/audits', 'user/projects', 'shared/project', 'history'] as $f) {
            $this->assertStringContainsString('ScoreSync::tick(', file_get_contents("$api/$f.php"), "$f.php no pone al día las notas");
        }
    }
}
