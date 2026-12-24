<?php
/**
 * Salud técnica de la página: archivos que ya no existen, contenido mixto,
 * dirección con y sin www, página 404 y errores de estructura.
 *
 * Los defectos que casi nadie tiene (frames, redirección por meta) solo se
 * mencionan cuando aparecen: aprobarlos siempre inflaba la nota.
 */

class PageHealthAnalyzer {
    /** Bytes que bastan para saber si un archivo existe */
    public const RESOURCE_BYTES = 1024;

    private HtmlParser $parser;
    private DOMXPath $xpath;
    private string $host;

    /** @param array $soft404 Resultado de PageLoader::detectSoft404() */
    public function __construct(private string $url, private string $html, private array $headers, private array $soft404 = []) {
        $this->parser = (new HtmlParser())->loadHtml($html);
        $this->xpath = new DOMXPath($this->parser->dom());
        $this->host = strtolower((string) parse_url($url, PHP_URL_HOST));
    }

    /** Direcciones que se piden junto al resto de la página (con redirecciones). */
    public static function requests(string $url): array {
        $twin = self::twinHost((string) parse_url($url, PHP_URL_HOST));
        return $twin === null ? [] : ["https://$twin/"];
    }

    public function analyze(): array {
        return ModuleResult::build('page_health', 'heart-pulse', [
            $this->checkMixedContent(),
            $this->checkBrokenResources(),
            $this->checkUrlResolution(),
            $this->checkCustom404(),
            $this->checkHtmlErrors(),
            $this->checkDoctype(),
            $this->checkCharset(),
            $this->checkMetaRefresh(),
            $this->checkFrames(),
            $this->checkLinkStats(),
        ]);
    }

    /** Archivos pedidos por http:// dentro de una página https. Un enlace a un sitio http no lo es. */
    private function checkMixedContent(): ?array {
        if (!str_starts_with($this->url, 'https://')) return null; // ya lo cuenta el certificado
        $find = function (string $query): array {
            $urls = [];
            foreach ($this->xpath->query($query) ?: [] as $node) $urls[] = trim($node->nodeValue);
            return array_values(array_unique($urls));
        };
        $http = fn(string $attr) => "starts-with(translate(normalize-space(@$attr), 'HTP', 'htp'), 'http://')";
        $blocked = $find("//script[{$http('src')}]/@src | //iframe[{$http('src')}]/@src | //link[contains(concat(' ', translate(@rel, 'STYLEH', 'styleh'), ' '), ' stylesheet ')][{$http('href')}]/@href | //object[{$http('data')}]/@data");
        $forms = $find("//form[{$http('action')}]/@action");
        $media = $find("//img[{$http('src')}]/@src | //img[{$http('data-src')}]/@data-src | //video[{$http('src')}]/@src | //audio[{$http('src')}]/@src | //source[{$http('src')}]/@src");

        $csp = ($this->headers['content-security-policy'] ?? '') . ' ' . implode(' ', $find('//meta[translate(@http-equiv, "CONTESURIYPL", "contesuriypl")="content-security-policy"]/@content'));
        // Con esta orden el navegador pide todo por https sin tocar la página.
        $upgraded = stripos($csp, 'upgrade-insecure-requests') !== false;

        $all = array_merge($blocked, $forms, $media);
        [$state, $score] = match (true) {
            $all === [] || $upgraded => ['ok', 100],
            $blocked !== [] => ['blocked', 45],
            $forms !== [] => ['form', 65],
            default => ['media', 75],
        };
        $vars = ['count' => count($all), 'list' => implode(', ', array_slice($all, 0, 3))];
        return Scoring::createMetric(
            'mixed_content',
            Translator::t('page_health.mixed.name'),
            $state === 'ok' ? 0 : count($all),
            Translator::t($state === 'ok' ? 'page_health.mixed.display.ok' : 'page_health.mixed.display.bad', $vars),
            $score,
            Translator::t("page_health.mixed.desc.$state", $vars),
            $state === 'ok' ? '' : Translator::t('page_health.mixed.recommend'),
            Translator::t('page_health.mixed.solution'),
            ['count' => $state === 'ok' ? 0 : count($all), 'resources' => array_slice($all, 0, 10)]
        );
    }

    /** Solo cuenta 404 y 410 a una descarga normal: un 403 o una demora no prueban que falte. */
    private function checkBrokenResources(): ?array {
        $sample = (new PageResources($this->url, $this->parser))->sample();
        if (!$sample) return null;
        $responses = Fetcher::multiGet(array_column($sample, 'url'), 8, true, self::RESOURCE_BYTES);
        $checked = 0;
        $broken = [];
        foreach ($sample as $i => $resource) {
            $status = $responses[$i]['statusCode'] ?? 0;
            if ($status > 0) $checked++;
            if (in_array($status, [404, 410], true)) $broken[] = ['url' => $resource['raw'], 'type' => $resource['type'], 'status' => $status];
        }
        $count = count($broken);
        $state = $checked === 0 ? 'unknown' : ($count === 0 ? 'ok' : 'bad');
        $vars = ['count' => $count, 'checked' => $checked, 'list' => implode(', ', array_map(fn($b) => basename((string) parse_url($b['url'], PHP_URL_PATH)) ?: $b['url'], array_slice($broken, 0, 5)))];
        return Scoring::createMetric(
            'broken_resources',
            Translator::t('page_health.broken.name'),
            $count,
            Translator::t("page_health.broken.display.$state", $vars),
            match (true) { $state === 'unknown' => null, $count === 0 => 100, $count === 1 => 75, $count <= 3 => 65, default => 45 },
            Translator::t("page_health.broken.desc.$state", $vars),
            $count > 0 ? Translator::t('page_health.broken.recommend') : '',
            Translator::t('page_health.broken.solution'),
            ['broken' => $broken, 'checked' => $checked]
        );
    }

    /** El mismo dominio con o sin www, o null si es un subdominio (blog.sitio.com no lleva www). */
    private static function twinHost(string $host): ?string {
        $host = strtolower($host);
        $domain = DomainName::registrable($host);
        if ($domain === null || DomainName::isHostedSubdomain($host)) return null;
        if ($host === $domain) return "www.$domain";
        return $host === "www.$domain" ? $domain : null;
    }

    /** La gente escribe la dirección con y sin www: ambas deben llegar al mismo sitio. */
    private function checkUrlResolution(): ?array {
        $twin = self::twinHost($this->host);
        if ($twin === null) return null;

        $variant = "https://$twin/";
        $response = Fetcher::get($variant, 8, true, 0);
        $badCertificate = Fetcher::isCertificateError($response);
        if ($response['statusCode'] === 0 && !$badCertificate) {
            // Un navegador prueba https y luego http.
            $http = Fetcher::get("http://$twin/", 8, true, 0);
            if ($http['statusCode'] > 0) [$variant, $response] = ["http://$twin/", $http];
        }
        $status = $response['statusCode'];
        $finalHost = strtolower((string) parse_url($response['finalUrl'] ?: $variant, PHP_URL_HOST));

        $state = match (true) {
            $badCertificate => 'certificate',
            $status === 0 => 'missing',
            $finalHost === $this->host => 'ok',
            $status >= 300 => 'unknown',
            $finalHost === $twin => $this->sharesCanonical($response['body']) ? 'ok' : 'split',
            default => 'unknown', // termina en otro dominio: puede ser a propósito
        };
        $score = ['ok' => 100, 'missing' => 75, 'certificate' => 65, 'split' => 65, 'unknown' => null][$state];
        $vars = ['host' => $this->host, 'twin' => $twin];
        return Scoring::createMetric(
            'url_resolution',
            Translator::t('page_health.urlres.name'),
            $state === 'unknown' ? null : $state === 'ok',
            Translator::t("page_health.urlres.display.$state", $vars),
            $score,
            Translator::t("page_health.urlres.desc.$state", $vars),
            $score !== null && $score < 100 ? Translator::t('page_health.urlres.recommend', $vars) : '',
            Translator::t('page_health.urlres.solution'),
            ['results' => [['variant' => $variant, 'redirectsTo' => $status > 0 ? $response['finalUrl'] : '—', 'matches' => $state === 'ok', 'status' => $status]]]
        );
    }

    /** Dos direcciones abiertas no duplican contenido si ambas señalan la misma como principal. */
    private function sharesCanonical(string $twinHtml): bool {
        $twin = (new HtmlParser())->loadHtml($twinHtml)->getLinkByRel('canonical');
        $own = $this->parser->getLinkByRel('canonical');
        return $twin !== null && $own !== null && rtrim($twin, '/') === rtrim($own, '/');
    }

    private function checkCustom404(): ?array {
        $status = (int) ($this->soft404['status'] ?? 0);
        if ($status === 0) return null;
        $state = match (true) {
            in_array($status, [404, 410], true) => 'ok',
            $status >= 200 && $status < 300 => 'soft',
            $status >= 300 && $status < 400 => 'redirect',
            default => 'other', // 403, 429 o 503: el sitio bloqueó la prueba
        };
        $vars = ['code' => $status];
        $score = ['ok' => 100, 'soft' => 60, 'redirect' => 75, 'other' => null][$state];
        return Scoring::createMetric(
            'custom_404',
            Translator::t('page_health.n404.name'),
            $state === 'other' ? null : $state === 'ok',
            Translator::t("page_health.n404.display.$state", $vars),
            $score,
            Translator::t("page_health.n404.desc.$state", $vars),
            $score !== null && $score < 100 ? Translator::t('page_health.n404.recommend') : '',
            Translator::t('page_health.n404.solution')
        );
    }

    /**
     * Fallos de estructura que sí cambian lo que ven Google o el navegador.
     * Omitir </body> es HTML válido, y los estilos en línea no son un error.
     */
    private function checkHtmlErrors(): array {
        $markup = HtmlParser::withoutBlocks($this->html, ['!--', 'script', 'style', 'template', 'textarea', 'noscript', 'svg']);
        $count = fn(string $pattern) => (int) preg_match_all($pattern, $markup);

        $errors = [];
        if ($count('/<title[\s>]/i') > $count('#</title\s*>#i')) $errors[] = Translator::t('page_health.htmlerr.err.unclosed', ['tag' => 'title']);
        foreach (['title' => $count('/<title[\s>]/i'), 'body' => $count('/<body[\s>]/i'), 'meta description' => count($this->parser->getMetaAll('description'))] as $tag => $times) {
            if ($times > 1) $errors[] = Translator::t('page_health.htmlerr.err.repeated', ['tag' => $tag, 'count' => $times]);
        }
        $deprecated = [];
        foreach (['center', 'font', 'marquee', 'blink', 'strike'] as $tag) {
            if ($this->xpath->query("//$tag")->length > 0) $deprecated[] = Translator::t('page_health.htmlerr.err.deprecated', ['tag' => $tag]);
        }

        $all = array_merge($errors, $deprecated);
        $state = $errors ? 'bad' : ($deprecated ? 'old' : 'ok');
        $vars = ['count' => count($all), 'list' => implode(', ', $all)];
        return Scoring::createMetric(
            'html_errors',
            Translator::t('page_health.htmlerr.name'),
            count($all),
            Translator::t($all ? 'page_health.htmlerr.display.bad' : 'page_health.htmlerr.display.ok', $vars),
            ['ok' => 100, 'bad' => 75, 'old' => null][$state],
            Translator::t("page_health.htmlerr.desc.$state", $vars),
            $all ? Translator::t('page_health.htmlerr.recommend') : '',
            Translator::t('page_health.htmlerr.solution'),
            ['errors' => $all, 'inlineStyles' => $this->xpath->query('//*[@style]')->length]
        );
    }

    private function checkDoctype(): array {
        $found = (bool) preg_match('/^(?:\xEF\xBB\xBF)?\s*(?:<\?xml[^>]*>\s*)?<!doctype\s+html/i', HtmlParser::withoutBlocks($this->html, ['!--']));
        $state = $found ? 'ok' : 'none';
        return Scoring::createMetric(
            'doctype',
            Translator::t('page_health.doctype.name'),
            $found,
            Translator::t("page_health.doctype.display.$state"),
            $found ? 100 : 65,
            Translator::t("page_health.doctype.desc.$state"),
            $found ? '' : Translator::t('page_health.doctype.recommend'),
            Translator::t('page_health.doctype.solution')
        );
    }

    /** Vale la codificación del header o la de la página: el navegador usa cualquiera. */
    private function checkCharset(): array {
        $charset = '';
        if (preg_match('/charset\s*=\s*["\']?([\w\-]+)/i', $this->headers['content-type'] ?? '', $m)) $charset = strtoupper($m[1]);
        elseif (preg_match('/<meta\s[^>]*charset\s*=\s*["\']?\s*([\w\-]+)/i', $this->html, $m)) $charset = strtoupper($m[1]);
        $state = match ($charset) { '' => 'none', 'UTF-8', 'UTF8' => 'utf8', default => 'other' };
        return Scoring::createMetric(
            'charset',
            Translator::t('page_health.charset.name'),
            $charset !== '' ? $charset : null,
            $charset !== '' ? $charset : Translator::t('page_health.charset.display.none'),
            ['utf8' => 100, 'other' => 80, 'none' => 65][$state],
            Translator::t("page_health.charset.desc.$state", ['charset' => $charset]),
            $state === 'utf8' ? '' : Translator::t('page_health.charset.recommend'),
            Translator::t('page_health.charset.solution')
        );
    }

    /** Solo la que lleva a otra dirección; recargar la portada de un diario es normal. */
    private function checkMetaRefresh(): ?array {
        foreach ($this->xpath->query('//meta[translate(@http-equiv, "REFSH", "refsh")="refresh"][not(ancestor::noscript)]/@content') ?: [] as $node) {
            if (!preg_match('/^\s*[\d.]*\s*[;,]\s*url\s*=\s*["\']?([^"\']+)/i', $node->nodeValue, $m)) continue;
            $target = PageResources::absolute($this->url, trim($m[1]));
            if ($target === null || rtrim($target, '/') === rtrim($this->url, '/')) continue;
            return Scoring::createMetric(
                'meta_refresh',
                Translator::t('page_health.mrefresh.name'),
                true,
                Translator::t('page_health.mrefresh.display'),
                60,
                Translator::t('page_health.mrefresh.desc', ['url' => $target]),
                Translator::t('page_health.mrefresh.recommend'),
                Translator::t('page_health.mrefresh.solution')
            );
        }
        return null;
    }

    private function checkFrames(): ?array {
        if (!preg_match('/<frameset[\s>]/i', $this->html)) return null;
        return Scoring::createMetric(
            'frames',
            Translator::t('page_health.frames.name'),
            true,
            Translator::t('page_health.frames.display'),
            45,
            Translator::t('page_health.frames.desc'),
            Translator::t('page_health.frames.recommend'),
            Translator::t('page_health.frames.solution')
        );
    }

    /** Informativo: no existe un número correcto de enlaces. */
    private function checkLinkStats(): array {
        $details = [];
        $internal = $nofollow = $extDofollow = 0;
        foreach ($this->parser->getLinks() as $link) {
            $href = trim($link['href']);
            if ($href === '' || $href[0] === '#' || preg_match('#^(?!https?:)[a-z][a-z0-9+.\-]*:#i', $href)) continue;
            $target = (string) parse_url(PageResources::absolute($this->url, $href) ?? '', PHP_URL_HOST);
            $isInternal = DomainName::sameSite($target, $this->host);
            $isNofollow = (bool) preg_match('/\b(?:nofollow|ugc|sponsored)\b/i', $link['rel']);
            if ($isInternal) $internal++;
            elseif (!$isNofollow) $extDofollow++;
            if ($isNofollow) $nofollow++;
            $details[] = [
                'href' => $href, 'anchor' => mb_substr($link['text'], 0, 80),
                'type' => $isInternal ? 'internal' : 'external', 'follow' => $isNofollow ? 'nofollow' : 'dofollow',
            ];
        }
        $total = count($details);
        $vars = ['total' => $total, 'internal' => $internal, 'external' => $total - $internal, 'nofollow' => $nofollow, 'dofollow' => $total - $nofollow, 'extDofollow' => $extDofollow];
        return Scoring::createMetric(
            'link_stats',
            Translator::t('page_health.links.name'),
            $total,
            Translator::t('page_health.links.display', $vars),
            null,
            Translator::t('page_health.links.desc', $vars),
            '',
            Translator::t('page_health.links.solution'),
            $vars + ['links' => array_slice($details, 0, 100)]
        );
    }
}
