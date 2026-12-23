<?php
/**
 * Verificaciones SEO de markup estructurado: cómo se ve el sitio al
 * compartirlo (Open Graph y X) y datos para Google (Schema.org).
 *
 * Sub-checker de SeoAnalyzer.
 */

class SeoMarkupChecker {
    public function __construct(private HtmlParser $parser) {}

    /** Título, descripción e imagen son lo que se ve al compartir; og:url y og:type tienen valor por defecto. */
    public function checkOpenGraph(): array {
        $tags = [];
        foreach (['og:title', 'og:description', 'og:image', 'og:url', 'og:type'] as $name) $tags[$name] = $this->parser->getMeta($name);
        $tags['og:image'] ??= $this->parser->getMeta('og:image:secure_url') ?? $this->parser->getMeta('og:image:url');
        $missing = array_values(array_filter(['og:title', 'og:description', 'og:image'], fn($name) => $tags[$name] === null));
        $state = match (true) {
            $missing === [] => 'ok',
            count($missing) === 3 => 'none',
            in_array('og:image', $missing, true) => 'no_image',
            default => 'partial',
        };
        $vars = ['missing' => implode(', ', $missing)];
        return Scoring::createMetric(
            'open_graph',
            Translator::t('seo.og.name'),
            count(array_filter($tags, fn($v) => $v !== null)),
            Translator::t("seo.og.display.$state", $vars),
            ['ok' => 100, 'partial' => 85, 'no_image' => 70, 'none' => 60][$state],
            Translator::t("seo.og.desc.$state", $vars),
            $state === 'ok' ? '' : Translator::t('seo.og.recommend', $vars),
            Translator::t('seo.og.solution'),
            ['tags' => $tags, 'missing' => $missing]
        );
    }

    /**
     * Informativo: X usa las etiquetas de Open Graph cuando faltan las suyas,
     * y si faltan las dos ya lo cuenta open_graph.
     */
    public function checkTwitterCards(): array {
        $tags = ['twitter:card' => $this->parser->getMeta('twitter:card')];
        $own = $tags['twitter:card'] !== null;
        foreach (['title', 'description', 'image'] as $name) {
            $value = $this->parser->getMeta("twitter:$name") ?? ($name === 'image' ? $this->parser->getMeta('twitter:image:src') : null);
            $tags["twitter:$name"] = $value ?? $this->parser->getMeta("og:$name");
        }
        $complete = $tags['twitter:title'] !== null && $tags['twitter:image'] !== null;
        $state = $own && $complete ? 'ok' : ($complete ? 'no_card' : 'none');
        return Scoring::createMetric(
            'twitter_cards',
            Translator::t('seo.twitter.name'),
            count(array_filter($tags, fn($v) => $v !== null)),
            Translator::t("seo.twitter.display.$state"),
            null,
            Translator::t("seo.twitter.desc.$state"),
            $state === 'no_card' ? Translator::t('seo.twitter.recommend') : '',
            Translator::t('seo.twitter.solution'),
            ['tags' => $tags]
        );
    }

    /** Vale cualquiera de los tres formatos que lee Google: JSON-LD, microdatos y RDFa. */
    public function checkStructuredData(): array {
        $types = [];
        $collect = function ($node) use (&$collect, &$types): void {
            if (!is_array($node)) return;
            foreach ((array) ($node['@type'] ?? []) as $type) {
                if (is_string($type)) $types[preg_replace('#^(?:https?://schema\.org/|schema:)#', '', $type)] = true;
            }
            foreach ($node as $child) $collect($child);
        };
        $blocks = $this->parser->getJsonLd();
        $collect($blocks);
        $xpath = new DOMXPath($this->parser->dom());
        foreach ($xpath->query('//*[contains(@itemtype, "schema.org/")]/@itemtype') ?: [] as $node) {
            foreach (preg_split('/\s+/', trim($node->nodeValue)) as $type) $types[basename($type)] = true;
        }
        foreach ($xpath->query('//*[contains(@vocab, "schema.org")]//@typeof | //*[contains(@vocab, "schema.org")]/@typeof') ?: [] as $node) {
            foreach (preg_split('/\s+/', trim($node->nodeValue)) as $type) $types[$type] = true;
        }
        $types = array_keys($types);

        $written = $xpath->query('//script[translate(normalize-space(@type), "LDJSON", "ldjson")="application/ld+json"]')->length;
        $state = match (true) {
            $types !== [] && $written > count($blocks) => 'partial',
            $types !== [] => 'ok',
            $written > count($blocks) => 'invalid',
            default => 'none',
        };
        $vars = ['count' => count($types), 'list' => implode(', ', array_slice($types, 0, 6)), 'broken' => $written - count($blocks)];
        return Scoring::createMetric(
            'structured_data',
            Translator::t('seo.schema.name'),
            $types !== [],
            Translator::t("seo.schema.display.$state", $vars),
            ['ok' => 100, 'partial' => 75, 'none' => 70, 'invalid' => 60][$state],
            Translator::t("seo.schema.desc.$state", $vars),
            $state === 'ok' ? '' : Translator::t($state === 'none' ? 'seo.schema.recommend.none' : 'seo.schema.recommend.invalid'),
            Translator::t('seo.schema.solution'),
            ['types' => $types, 'schemaCount' => count($blocks)]
        );
    }

    /** Se menciona si existe; no ofrecer un feed no es un problema. */
    public function checkRssFeeds(): ?array {
        $feeds = [];
        foreach ((new DOMXPath($this->parser->dom()))->query('//link[@href and (contains(@type, "rss+xml") or contains(@type, "atom+xml"))]') ?: [] as $link) {
            $feeds[] = ['url' => $link->getAttribute('href'), 'type' => str_contains($link->getAttribute('type'), 'atom') ? 'Atom' : 'RSS'];
        }
        if (!$feeds) return null;
        $vars = ['count' => count($feeds)];
        return Scoring::createMetric(
            'rss_feeds',
            Translator::t('seo.rss.name'),
            count($feeds),
            Translator::t('seo.rss.display', $vars),
            null,
            Translator::t('seo.rss.desc', $vars),
            '',
            Translator::t('seo.rss.solution'),
            ['feeds' => array_slice($feeds, 0, 10)]
        );
    }
}
