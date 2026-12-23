<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\Test;

/** Lectura de PageSpeed con salidas reales (recortadas) de Lighthouse 13.9.1 y 12.2.1. */
final class PageSpeedTest extends ScanTestCase
{
    private function parse(string $fixture, ?callable $change = null): array
    {
        $data = json_decode($this->fixture($fixture), true);
        if ($change !== null) $change($data['lighthouseResult']['audits'], $data);
        return PageSpeed::parse(['statusCode' => 200, 'body' => json_encode($data)], 'mobile', 'https://sitio.com/');
    }

    #[Test]
    public function observed_times_are_the_measured_ones_and_not_the_simulated(): void
    {
        $r = $this->parse('psi-lighthouse-13.json');
        $this->assertSame(['ttfb' => 10.0, 'fcp' => 223.0, 'lcp' => 1222.0, 'dcl' => 190.0, 'load' => 192.0], $r['observed']);
        $this->assertGreaterThan(5000, $r['lcp'], 'la métrica principal sigue siendo la simulada');
    }

    #[Test]
    public function observed_ttfb_falls_back_to_the_main_document_request(): void
    {
        $r = $this->parse('psi-lighthouse-12.json');
        $this->assertSame(['ttfb' => 5.9, 'fcp' => 410.0, 'lcp' => 1932.0, 'dcl' => 383.0, 'load' => 389.0], $r['observed']);

        $r = $this->parse('psi-lighthouse-12.json', function (array &$audits) {
            unset($audits['server-response-time'], $audits['metrics']);
        });
        $this->assertSame(['ttfb' => null, 'fcp' => null, 'lcp' => null, 'dcl' => null, 'load' => null], $r['observed']);
    }

    #[Test]
    public function network_requests_keep_milliseconds_queue_time_and_priority(): void
    {
        $requests = $this->parse('psi-lighthouse-13.json')['networkRequests'];
        // Antes un inicio menor de 100 ms se multiplicaba por 1000.
        $this->assertSame([0.0, 1.7, 9.3, 'VeryHigh'], [$requests[0]['startTime'], $requests[0]['networkStart'], $requests[0]['endTime'], $requests[0]['priority']]);
        $this->assertSame([25.8, 34.1, 80.7, 'High'], [$requests[2]['startTime'], $requests[2]['networkStart'], $requests[2]['endTime'], $requests[2]['priority']]);

        // Formato antiguo: startTime/endTime y sin los campos nuevos.
        $old = $this->parse('psi-lighthouse-12.json', function (array &$audits) {
            $audits['network-requests']['details']['items'] = [['url' => 'https://sitio.com/', 'startTime' => 40, 'endTime' => 300]];
        })['networkRequests'][0];
        $this->assertSame([40.0, null, 300.0, ''], [$old['startTime'], $old['networkStart'], $old['endTime'], $old['priority']]);
    }

    #[Test]
    public function opportunities_include_the_lighthouse_13_insights(): void
    {
        $byId = array_column($this->parse('psi-lighthouse-13.json')['opportunities'], null, 'id');
        $this->assertSame(['unused-javascript', 'render-blocking-insight', 'forced-reflow-insight'], array_keys($byId));
        $this->assertSame(800, $byId['render-blocking-insight']['savings']);
        $this->assertSame('Render-blocking requests', $byId['render-blocking-insight']['title']);
        $this->assertStringContainsString('820', $byId['render-blocking-insight']['displayValue']);
        // Las aprobadas y las que solo informan no son oportunidades.
        $this->assertArrayNotHasKey('image-delivery-insight', $byId);
        $this->assertArrayNotHasKey('third-parties-insight', $byId);
    }

    #[Test]
    public function an_old_audit_and_its_replacement_are_listed_once(): void
    {
        $old = ['id' => 'render-blocking-resources', 'title' => 'Antigua', 'score' => 0, 'details' => ['overallSavingsMs' => 900]];
        $both = $this->parse('psi-lighthouse-13.json', function (array &$audits) use ($old) {
            $audits['render-blocking-resources'] = $old;
        });
        $this->assertNotContains('render-blocking-resources', array_column($both['opportunities'], 'id'));

        $onlyOld = $this->parse('psi-lighthouse-13.json', function (array &$audits) use ($old) {
            $audits['render-blocking-resources'] = $old;
            unset($audits['render-blocking-insight']);
        });
        $this->assertSame(900, array_column($onlyOld['opportunities'], 'savings', 'id')['render-blocking-resources']);
    }

    #[Test]
    public function classic_opportunities_still_work(): void
    {
        $ids = array_column($this->parse('psi-lighthouse-12.json')['opportunities'], 'savings', 'id');
        $this->assertSame(['unused-javascript' => 1640, 'dom-size' => 900], $ids);
    }

    #[Test]
    public function lcp_and_cls_elements_are_read_from_the_insights(): void
    {
        $r = $this->parse('psi-lighthouse-13.json');
        $this->assertStringContainsString('h1.text-xl', $r['lcpElement']['selector']);
        $this->assertStringStartsWith('<h1', $r['lcpElement']['snippet']);
        // El mismo elemento se movió varias veces: aparece una sola vez y sin la fila "Total".
        $this->assertCount(1, $r['clsElements']);
        $this->assertStringContainsString('span.font-bold', $r['clsElements'][0]['selector']);

        // Formato de Lighthouse 10-12.
        $r = $this->parse('psi-lighthouse-12.json', function (array &$audits) {
            $audits['largest-contentful-paint-element'] = ['details' => ['type' => 'list', 'items' => [
                ['type' => 'table', 'items' => [['node' => ['selector' => 'img.hero', 'snippet' => '<img class="hero">']]]],
                ['type' => 'table', 'items' => [['phase' => 'TTFB', 'timing' => 400]]],
            ]]];
        });
        $this->assertSame('img.hero', $r['lcpElement']['selector']);
    }

    #[Test]
    public function field_data_says_if_it_is_from_the_page_or_the_whole_domain(): void
    {
        $crux = $this->parse('psi-lighthouse-13.json')['crux'];
        $this->assertSame('page', $crux['scope']);
        $this->assertSame(620, array_column($crux['metrics'], 'percentile', 'label')['INP']);

        $crux = $this->parse('psi-lighthouse-13.json', function (array &$audits, array &$data) {
            $data['originLoadingExperience'] = $data['loadingExperience'];
            $data['loadingExperience'] = ['initial_url' => 'https://sitio.com/'];
        })['crux'];
        $this->assertSame('origin', $crux['scope']);
    }

    #[Test]
    public function a_failed_answer_has_no_score_and_no_numbers(): void
    {
        $r = PageSpeed::parse(['statusCode' => 429, 'body' => '{"error":{"code":429,"message":"Quota exceeded"}}'], 'mobile', 'https://sitio.com/');
        $this->assertNull($r['score']);
        $this->assertNull($r['lcp']);
        $this->assertNull($r['observed']['lcp']);
    }
}
