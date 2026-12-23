<?php
/**
 * Analiza factores SEO del sitio.
 *
 * Orquestador delgado que delega a 3 sub-checkers:
 *   - SeoOnPageChecker    (título, descripción, encabezados, imágenes, contenido)
 *   - SeoMarkupChecker    (Open Graph, X, Schema.org, RSS)
 *   - SeoTechnicalChecker (indexación, sitemap, robots.txt, canonical, hreflang)
 *
 * El HTML se interpreta una sola vez y se comparte el HtmlParser.
 */

class SeoAnalyzer {
    private HtmlParser $parser;
    private string $origin;

    public function __construct(private string $url, string $html, private array $headers) {
        $this->parser = (new HtmlParser())->loadHtml($html);
        $this->origin = SiteUrls::detect($url, $html, $headers)->origin;
    }

    public function analyze(): array {
        $onPage = new SeoOnPageChecker($this->url, $this->origin, $this->parser);
        $markup = new SeoMarkupChecker($this->parser);
        $technical = new SeoTechnicalChecker($this->url, $this->origin, $this->headers, $this->parser);

        return ModuleResult::build('seo', 'search', [
            $technical->checkMetaRobots(),
            $technical->checkRobots(),
            $onPage->checkTitle(),
            $onPage->checkMetaDescription(),
            $onPage->checkSerpPreview(),
            $onPage->checkH1(),
            $onPage->checkContent(),
            $onPage->checkImagesAlt(),
            $technical->checkSitemap(),
            $technical->checkCanonical(),
            $markup->checkStructuredData(),
            $markup->checkOpenGraph(),
            $markup->checkTwitterCards(),
            $onPage->checkLanguage(),
            $onPage->checkFavicon(),
            $onPage->checkHeadingHierarchy(),
            $technical->checkHreflang(),
            $onPage->checkOversizedAlt(),
            $onPage->checkKeywords(),
            $markup->checkRssFeeds(),
        ]);
    }
}
