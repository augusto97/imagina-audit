<?php
/**
 * Verificaciones SEO técnicas: indexación, sitemap, robots.txt, canonical y hreflang.
 *
 * Sub-checker de SeoAnalyzer.
 */

class SeoTechnicalChecker {
    /** Tamaño que se lee de cada sitemap: basta para reconocerlo y contar */
    public const MAX_BYTES = 1000000;
    private const SITEMAPS = ['/sitemap.xml', '/sitemap_index.xml', '/wp-sitemap.xml'];

    private ?RobotsTxt $robots = null;
    private bool $robotsUnknown = false;

    /** @param string $url Dirección de la página; robots.txt y sitemap se buscan en la raíz del dominio */
    public function __construct(private string $url, private string $origin, private array $headers, private HtmlParser $parser) {
        $response = Fetcher::get("$origin/robots.txt", 6, true, 0, self::MAX_BYTES);
        if (RobotsTxt::isValid($response)) $this->robots = new RobotsTxt($response['body']);
        // Un bloqueo o una caída no dicen si el archivo existe.
        else $this->robotsUnknown = !in_array($response['statusCode'], [200, 404, 410], true);
    }

    /** Direcciones que se piden junto al resto de la página (con redirecciones, MAX_BYTES). */
    public static function requests(string $origin): array {
        return array_map(fn($path) => $origin . $path, array_merge(['/robots.txt'], self::SITEMAPS));
    }

    /** ¿La página le pide a Google que no la muestre? Vale la etiqueta y también el header. */
    public function checkMetaRobots(): array {
        $sources = [];
        foreach (['robots', 'googlebot'] as $name) {
            foreach ($this->parser->getMetaAll($name) as $value) $sources["<meta name=\"$name\">"][] = strtolower($value);
        }
        // X-Robots-Tag: "noindex" o "otherbot: noindex, nofollow, googlebot: noarchive"
        $agent = '';
        foreach (preg_split('/[,\n]/', strtolower($this->headers['x-robots-tag'] ?? '')) ?: [] as $token) {
            if (preg_match('/^\s*([\w\-]+)\s*:\s*(.*)$/', $token, $m) && !in_array($m[1], ['unavailable_after', 'max-snippet', 'max-image-preview', 'max-video-preview'], true)) {
                [$agent, $token] = [$m[1], $m[2]];
            }
            if (in_array($agent, ['', 'googlebot'], true) && trim($token) !== '') $sources['X-Robots-Tag'][] = trim($token);
        }
        $directives = [];
        foreach ($sources as $source => $values) {
            foreach (preg_split('/[\s,]+/', implode(',', $values)) as $directive) $directives[$directive] ??= $source;
        }

        $state = match (true) {
            isset($directives['noindex']) || isset($directives['none']) => 'noindex',
            isset($directives['nofollow']) => 'nofollow',
            default => 'ok',
        };
        $vars = ['source' => $directives['noindex'] ?? $directives['none'] ?? $directives['nofollow'] ?? ''];
        return Scoring::createMetric(
            'meta_robots',
            Translator::t('seo.metarobots.name'),
            $state !== 'noindex',
            Translator::t("seo.metarobots.display.$state"),
            ['ok' => 100, 'nofollow' => 60, 'noindex' => 5][$state],
            Translator::t("seo.metarobots.desc.$state", $vars),
            $state === 'ok' ? '' : Translator::t("seo.metarobots.recommend.$state"),
            Translator::t('seo.metarobots.solution'),
            ['hasNoindex' => $state === 'noindex', 'hasNofollow' => isset($directives['nofollow']) || isset($directives['none'])]
        );
    }

    /** No tener robots.txt es válido para Google; bloquearle la página, no. */
    public function checkRobots(): array {
        $path = (parse_url($this->url, PHP_URL_PATH) ?: '/') . (($query = parse_url($this->url, PHP_URL_QUERY)) ? "?$query" : '');
        $state = match (true) {
            $this->robots === null => $this->robotsUnknown ? 'unknown' : 'none',
            !$this->robots->allowsGoogle($path) => 'blocks',
            default => 'ok',
        };
        $vars = ['lines' => $this->robots->lines ?? 0, 'disallow' => $this->robots->disallows ?? 0];
        return Scoring::createMetric(
            'robots',
            Translator::t('seo.robots.name'),
            $this->robots !== null,
            Translator::t("seo.robots.display.$state", $vars),
            ['ok' => 100, 'none' => null, 'unknown' => null, 'blocks' => 5][$state],
            Translator::t("seo.robots.desc.$state", $vars),
            in_array($state, ['none', 'blocks'], true) ? Translator::t("seo.robots.recommend.$state") : '',
            Translator::t('seo.robots.solution'),
            ['lineCount' => $vars['lines'], 'disallowCount' => $vars['disallow'], 'hasSitemap' => (bool) ($this->robots->sitemaps ?? []), 'blocksAll' => $state === 'blocks']
        );
    }

    public function checkSitemap(): array {
        // Primero lo que anuncia robots.txt; puede estar en cualquier dirección.
        $candidates = [];
        foreach (array_slice($this->robots->sitemaps ?? [], 0, 3) as $url) {
            $absolute = PageResources::absolute($this->origin . '/', $url);
            if ($absolute !== null) $candidates[] = $absolute;
        }
        $announced = count($candidates);
        foreach (self::SITEMAPS as $path) $candidates[] = $this->origin . $path;

        $found = null;
        $uncertain = false;
        foreach (array_unique($candidates) as $candidate) {
            $response = Fetcher::get($candidate, 6, true, 0, self::MAX_BYTES);
            $found = self::parseSitemap($response, $candidate);
            if ($found !== null) break;
            if (!in_array($response['statusCode'], [200, 404, 410], true)) $uncertain = true;
        }
        $state = match (true) {
            $found !== null => 'ok',
            $uncertain => 'unknown',
            $announced > 0 => 'broken',
            default => 'none',
        };
        $path = $found !== null && str_starts_with($found['url'], $this->origin) ? substr($found['url'], strlen($this->origin)) : ($found['url'] ?? $candidates[0]);
        $vars = ['path' => $path, 'count' => $found['count'] ?? 0];
        $kind = $found === null ? $state : ($found['count'] === 0 ? 'ok' : ($found['isIndex'] ? 'index' : 'urls'));
        return Scoring::createMetric(
            'sitemap',
            Translator::t('seo.sitemap.name'),
            $found !== null,
            Translator::t("seo.sitemap.display.$kind", $vars),
            ['ok' => 100, 'unknown' => null, 'broken' => 60, 'none' => 65][$state],
            Translator::t("seo.sitemap.desc.$kind", $vars),
            in_array($state, ['broken', 'none'], true) ? Translator::t('seo.sitemap.recommend') : '',
            Translator::t('seo.sitemap.solution'),
            $found === null ? [] : ['url' => $path, 'isIndex' => $found['isIndex'], 'count' => $found['count']]
        );
    }

    /** Exige que el contenido sea un sitemap: muchos sitios responden 200 con una página normal. */
    private static function parseSitemap(array $response, string $url): ?array {
        $body = self::sitemapBody($response);
        if ($body === null) return null;
        if (preg_match('/<(?:\w+:)?sitemapindex[\s>]/i', $body)) {
            return ['url' => $url, 'isIndex' => true, 'count' => (int) preg_match_all('/<(?:\w+:)?sitemap[\s>]/i', $body)];
        }
        if (preg_match('/<(?:\w+:)?urlset[\s>]/i', $body)) {
            return ['url' => $url, 'isIndex' => false, 'count' => (int) preg_match_all('/<(?:\w+:)?url[\s>]/i', $body)];
        }
        // También puede ser una lista de direcciones en texto plano.
        if (preg_match('/\.txt$/i', $url) && preg_match_all('#^https?://\S+$#m', $body) > 0) {
            return ['url' => $url, 'isIndex' => false, 'count' => (int) preg_match_all('#^https?://\S+$#m', $body)];
        }
        return null;
    }

    /** Contenido de un sitemap descargado, descomprimido si hace falta. */
    public static function sitemapBody(array $response): ?string {
        if ($response['statusCode'] !== 200) return null;
        return str_starts_with($response['body'], "\x1f\x8b") ? self::gunzip($response['body']) : $response['body'];
    }

    /** Descomprime por partes y se detiene pronto: 1 MB comprimido puede ocupar 1 GB. */
    private static function gunzip(string $data): string {
        $inflate = inflate_init(ZLIB_ENCODING_GZIP);
        $text = '';
        foreach (str_split($data, 4096) as $chunk) {
            $part = @inflate_add($inflate, $chunk);
            if ($part === false) break;
            $text .= $part;
            if (strlen($text) > 5 * self::MAX_BYTES) break;
        }
        return $text;
    }

    public function checkCanonical(): array {
        $canonicals = [];
        foreach ((new DOMXPath($this->parser->dom()))->query('//link[@rel and @href]') ?: [] as $link) {
            if (!in_array('canonical', preg_split('/\s+/', strtolower($link->getAttribute('rel'))), true)) continue;
            $url = PageResources::absolute($this->url, $link->getAttribute('href'));
            if ($url !== null) $canonicals[self::normalize($url)] = $url;
        }
        $canonical = $canonicals ? reset($canonicals) : null;
        $host = (string) parse_url($this->url, PHP_URL_HOST);
        $state = match (true) {
            $canonical === null => 'none',
            count($canonicals) > 1 => 'several',
            isset($canonicals[self::normalize($this->url)]) => 'self',
            !DomainName::sameSite((string) parse_url($canonical, PHP_URL_HOST), $host) => 'external',
            default => 'other',
        };
        $vars = ['canonical' => $canonical ?? '', 'count' => count($canonicals), 'list' => implode(', ', $canonicals)];
        return Scoring::createMetric(
            'canonical',
            Translator::t('seo.canonical.name'),
            $canonical,
            Translator::t("seo.canonical.display.$state", $vars),
            ['self' => 100, 'none' => 75, 'other' => 65, 'several' => 55, 'external' => 50][$state],
            Translator::t("seo.canonical.desc.$state", $vars),
            $state === 'self' ? '' : Translator::t("seo.canonical.recommend.$state"),
            Translator::t('seo.canonical.solution'),
            ['canonical' => $canonical, 'isSelfReferencing' => $state === 'self', 'all' => array_values($canonicals)]
        );
    }

    /** http/https, www, la barra final y los parámetros de campaña no cambian la página. */
    private static function normalize(string $url): string {
        $p = parse_url(strtolower($url)) ?: [];
        parse_str($p['query'] ?? '', $query);
        $query = array_filter($query, fn($k) => !preg_match('/^(?:utm_\w+|gclid|fbclid)$/', (string) $k), ARRAY_FILTER_USE_KEY);
        return preg_replace('/^www\./', '', $p['host'] ?? '') . rtrim(rawurldecode($p['path'] ?? ''), '/') . ($query ? '?' . http_build_query($query) : '');
    }

    /** Solo aplica a sitios en varios idiomas: en los demás no hay nada que revisar. */
    public function checkHreflang(): ?array {
        $languages = [];
        foreach ((new DOMXPath($this->parser->dom()))->query('//link[@hreflang]/@hreflang') ?: [] as $node) $languages[] = trim($node->nodeValue);
        $languages = array_values(array_unique(array_filter($languages)));
        if (!$languages) return null;

        // Errores frecuentes que Google descarta: en-UK (es GB), es-LA (es 419), en-EU, español.
        $invalid = array_values(array_filter($languages, fn($code) => strtolower($code) !== 'x-default'
            && (!preg_match('/^[a-z]{2,3}(?:-[a-z]{4})?(?:-(?:[a-z]{2}|419))?$/i', $code) || preg_match('/-(?:uk|eu)$|^es-la$/i', $code))));
        $state = $invalid ? 'invalid' : 'ok';
        $vars = ['count' => count($languages), 'list' => implode(', ', array_slice($languages, 0, 6)), 'invalid' => implode(', ', $invalid)];
        return Scoring::createMetric(
            'hreflang',
            Translator::t('seo.hreflang.name'),
            true,
            Translator::t('seo.hreflang.display', $vars),
            $invalid ? 70 : 100,
            Translator::t("seo.hreflang.desc.$state", $vars),
            $invalid ? Translator::t('seo.hreflang.recommend', $vars) : '',
            Translator::t('seo.hreflang.solution'),
            ['languages' => $languages, 'hasXDefault' => in_array('x-default', array_map('strtolower', $languages), true)]
        );
    }
}
