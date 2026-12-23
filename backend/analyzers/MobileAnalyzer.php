<?php
/**
 * Compatibilidad móvil: viewport, diseño adaptable y velocidad en celular.
 */

class MobileAnalyzer {
    private const MAX_STYLESHEETS = 6;
    private const CSS_BYTES = 400000;

    private HtmlParser $parser;

    public function __construct(private string $html, private ?int $mobileScore, private string $url) {
        $this->parser = (new HtmlParser())->loadHtml($html);
    }

    /** Hojas de estilo que se descargan junto al resto de la página. */
    public static function stylesheets(string $url, HtmlParser $parser): array {
        return (new PageResources($url, $parser))->stylesheets(self::MAX_STYLESHEETS);
    }

    public static function fetchStylesheets(array $urls): array {
        return Fetcher::multiGet($urls, 6, true, self::CSS_BYTES);
    }

    public function analyze(): array {
        return ModuleResult::build('mobile', 'smartphone', [
            $this->viewportMetric(),
            $this->responsiveMetric(),
            $this->speedMetric(),
        ]);
    }

    private function viewportMetric(): array {
        $viewport = $this->parser->getViewport();
        $rules = [];
        foreach (preg_split('/[,;]/', strtolower($viewport ?? '')) as $pair) {
            [$key, $value] = array_pad(array_map('trim', explode('=', $pair, 2)), 2, '');
            if ($key !== '') $rules[$key] = $value;
        }
        $scale = $rules['maximum-scale'] ?? null;
        $state = match (true) {
            $viewport === null || trim($viewport) === '' => 'missing',
            is_numeric($rules['width'] ?? null) => 'fixed',
            // initial-scale=1 sin width equivale a width=device-width.
            ($rules['width'] ?? '') !== 'device-width' && (float) ($rules['initial-scale'] ?? 0) !== 1.0 => 'incomplete',
            in_array($rules['user-scalable'] ?? '', ['no', '0'], true) || (is_numeric($scale) && (float) $scale < 2) => 'no_zoom',
            default => 'ok',
        };
        return Scoring::createMetric(
            'viewport',
            Translator::t('mobile.viewport.name'),
            $viewport,
            $viewport !== null && trim($viewport) !== '' ? mb_substr($viewport, 0, 100) : Translator::t('mobile.viewport.display.missing'),
            ['ok' => 100, 'no_zoom' => 79, 'incomplete' => 55, 'fixed' => 35, 'missing' => 20][$state],
            Translator::t("mobile.viewport.desc.$state"),
            $state === 'ok' ? '' : Translator::t('mobile.viewport.recommendation.' . ($state === 'no_zoom' ? 'zoom' : 'fix')),
            Translator::t('mobile.viewport.solution')
        );
    }

    /**
     * ¿El diseño se adapta? Se mira el CSS de verdad. Si no se pudo leer todo,
     * no encontrar reglas no prueba nada y no se puntúa.
     */
    private function responsiveMetric(): array {
        $signs = [];
        $media = '/@(?:media|container)[^{]*\((?:min|max)-(?:device-)?(?:width|inline-size)|@media[^{]*\(\s*(?:width|\d+(?:px|r?em)\s*[<>])/i';

        foreach ($this->parser->getImages() as $img) {
            if ($img['srcset'] !== '') { $signs['srcset'] = true; break; }
        }
        if ($this->parser->containsPattern('/<source[^>]+(?:srcset|media)=/i')) $signs['srcset'] = true;
        if ($this->parser->containsPattern($media) || $this->parser->containsPattern('/<link[^>]+media=["\'][^"\']*(?:min|max)-width/i')) $signs['media'] = true;
        if ($this->parser->containsPattern('/class=["\'][^"\']*\b(?:col-(?:xs|sm|md|lg|xl)-\d|(?:sm|md|lg):[a-z]|elementor-(?:tablet|mobile|hidden)|et_pb_)/i')) $signs['framework'] = true;

        $all = (new PageResources($this->url, $this->parser))->stylesheets(PHP_INT_MAX);
        $complete = count($all) <= self::MAX_STYLESHEETS;
        if (!isset($signs['media'])) {
            foreach (self::fetchStylesheets(array_slice($all, 0, self::MAX_STYLESHEETS)) as $response) {
                if ($response['statusCode'] !== 200 || $response['truncated']) $complete = false;
                if ($response['statusCode'] === 200 && preg_match($media, $response['body'])) {
                    $signs['media'] = true;
                    break;
                }
            }
        }

        $adapts = isset($signs['media']) || isset($signs['framework']);
        $state = $adapts ? 'ok' : ($complete ? 'missing' : 'unknown');
        $vars = ['list' => implode(', ', array_map(fn($s) => Translator::t("mobile.responsive.sign.$s"), array_keys($signs)))];
        return Scoring::createMetric(
            'responsive',
            Translator::t('mobile.responsive.name'),
            $state === 'unknown' ? null : $adapts,
            Translator::t("mobile.responsive.display.$state", $vars),
            ['ok' => 100, 'missing' => 55, 'unknown' => null][$state],
            Translator::t("mobile.responsive.desc.$state", $vars),
            $state === 'missing' ? Translator::t('mobile.responsive.recommendation') : '',
            Translator::t('mobile.responsive.solution'),
            ['indicators' => array_keys($signs)]
        );
    }

    /** Dato de contexto: la nota de velocidad ya cuenta en el módulo de rendimiento. */
    private function speedMetric(): ?array {
        if ($this->mobileScore === null) return null;
        $vars = ['score' => $this->mobileScore];
        return Scoring::createMetric(
            'mobile_speed',
            Translator::t('mobile.mobile_speed.name'),
            $this->mobileScore,
            "{$this->mobileScore}/100",
            null,
            Translator::t('mobile.mobile_speed.desc', $vars),
            '',
            Translator::t('mobile.mobile_speed.solution')
        );
    }
}
