<?php
/**
 * Verificaciones SEO on-page: título, descripción, encabezados, imágenes y contenido.
 *
 * Sub-checker de SeoAnalyzer. Recibe un HtmlParser ya inicializado para no
 * interpretar el HTML en cada verificación.
 */

class SeoOnPageChecker {
    private const GENERIC_TITLES = ['home', 'home page', 'homepage', 'inicio', 'página principal', 'pagina principal', 'página de inicio', 'untitled', 'sin título', 'mi sitio', 'my site', 'my blog', 'mi blog', 'welcome', 'bienvenido', 'bienvenidos', 'new page', 'index', 'wordpress', 'just another wordpress site'];
    private const STOPWORDS = ['para', 'como', 'este', 'esta', 'estos', 'estas', 'pero', 'más', 'todo', 'todos', 'toda', 'todas', 'tiene', 'tienen', 'puede', 'puedes', 'hace', 'cada', 'entre', 'desde', 'hasta', 'sobre', 'también', 'cuando', 'donde', 'porque', 'nuestro', 'nuestra', 'nuestros', 'nuestras', 'solo', 'sólo', 'años', 'quiero', 'aquí', 'mejor', 'mejores', 'that', 'with', 'from', 'your', 'this', 'have', 'will', 'been', 'more', 'which', 'their', 'they', 'what', 'than', 'other', 'into', 'could', 'would', 'make', 'like', 'just', 'some', 'when', 'about', 'com', 'https', 'http', 'www'];

    private ?string $text = null;

    /** @param string $origin Raíz del dominio, para /favicon.ico */
    public function __construct(private string $url, private string $origin, private HtmlParser $parser) {}

    /** Direcciones que se piden junto al resto de la página (con redirecciones). */
    public static function requests(string $origin): array {
        return ["$origin/favicon.ico"];
    }

    /** Vista previa en Google. Informativa: el título, la descripción y el icono ya se evalúan aparte. */
    public function checkSerpPreview(): array {
        $title = $this->parser->getTitle() ?? '';
        $description = $this->parser->getMeta('description') ?? '';
        return Scoring::createMetric(
            'serp_preview',
            Translator::t('seo.serp.name'),
            null,
            mb_strimwidth($title !== '' ? $title : Translator::t('seo.serp.no_title'), 0, 70, '…'),
            null,
            Translator::t('seo.serp.desc'),
            '',
            Translator::t('seo.serp.solution'),
            [
                'title' => $title, 'description' => $description, 'domain' => parse_url($this->url, PHP_URL_HOST) ?: $this->url,
                'titleLength' => mb_strlen($title), 'descriptionLength' => mb_strlen($description),
            ]
        );
    }

    public function checkTitle(): array {
        $title = $this->parser->getTitle();
        $length = mb_strlen($title ?? '');
        // "Bienvenidos al Hotel X" es un buen título; "Bienvenidos" a secas no.
        $isGeneric = in_array(mb_strtolower(trim((string) $title, " \t.-–|!¡")), self::GENERIC_TITLES, true);
        $state = match (true) {
            $length === 0 => 'none',
            $isGeneric => 'generic',
            $length < 15 => 'short',
            $length > 70 => 'long',
            default => 'ok',
        };
        $vars = ['title' => (string) $title, 'length' => $length];
        return Scoring::createMetric(
            'title',
            Translator::t('seo.title.name'),
            $title,
            $title !== null ? Translator::t('seo.title.display', ['title' => mb_strimwidth($title, 0, 60, '…'), 'length' => $length]) : Translator::t('seo.title.display.none'),
            ['none' => 40, 'generic' => 55, 'short' => 70, 'long' => 85, 'ok' => 100][$state],
            Translator::t("seo.title.desc.$state", $vars),
            $state === 'ok' ? '' : Translator::t("seo.title.recommend.$state"),
            Translator::t('seo.title.solution'),
            ['fullTitle' => $title, 'length' => $length]
        );
    }

    public function checkMetaDescription(): array {
        $description = $this->parser->getMeta('description');
        $length = mb_strlen($description ?? '');
        $state = match (true) {
            $length === 0 => 'none',
            $length < 50 => 'short',
            $length > 170 => 'long',
            default => 'ok',
        };
        $vars = ['length' => $length, 'preview' => mb_strimwidth((string) $description, 0, 100, '…')];
        return Scoring::createMetric(
            'meta_description',
            Translator::t('seo.metadesc.name'),
            $description,
            $length > 0 ? Translator::t('seo.metadesc.display', ['preview' => mb_strimwidth((string) $description, 0, 55, '…'), 'length' => $length]) : Translator::t('seo.metadesc.display.none'),
            // Google la reescribe a menudo: no tenerla resta clics, no posiciones.
            ['none' => 65, 'short' => 78, 'long' => 88, 'ok' => 100][$state],
            Translator::t("seo.metadesc.desc.$state", $vars),
            $state === 'ok' ? '' : Translator::t('seo.metadesc.recommend'),
            Translator::t('seo.metadesc.solution'),
            ['fullDescription' => $description, 'length' => $length]
        );
    }

    /** Google acepta varios H1; lo que cuenta es que haya un título principal con texto. */
    public function checkH1(): array {
        $texts = [];
        foreach ($this->parser->getHeadings() as $h) {
            if ($h['level'] === 1 && $h['text'] !== '') $texts[] = $h['text'];
        }
        $count = count($texts);
        $state = $count === 0 ? 'none' : ($count === 1 ? 'ok' : 'several');
        $vars = ['count' => $count, 'text' => mb_strimwidth($texts[0] ?? '', 0, 120, '…')];
        return Scoring::createMetric(
            'h1',
            Translator::t('seo.h1.name'),
            $count,
            Translator::t("seo.h1.display.$state", ['count' => $count, 'text' => mb_strimwidth($texts[0] ?? '', 0, 48, '…')]),
            $count === 0 ? 65 : 100,
            Translator::t("seo.h1.desc.$state", $vars),
            $count === 0 ? Translator::t('seo.h1.recommend') : '',
            Translator::t('seo.h1.solution'),
            ['h1Texts' => array_slice($texts, 0, 10)]
        );
    }

    /** Sugerencia: el orden ayuda a lectores de pantalla, pero Google no lo castiga. */
    public function checkHeadingHierarchy(): array {
        $headings = array_values(array_filter($this->parser->getHeadings(), fn($h) => $h['text'] !== ''));
        $counts = array_fill_keys(['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], 0);
        $jumps = [];
        $previous = null;
        foreach ($headings as $h) {
            $counts["h{$h['level']}"]++;
            if ($previous !== null && $h['level'] > $previous + 1) $jumps["H$previous → H{$h['level']}"] = true;
            $previous = $h['level'];
        }
        $state = !$headings ? 'none' : ($jumps ? 'jumps' : 'ok');
        $summary = implode(' · ', array_map(fn($tag, $n) => strtoupper($tag) . ": $n", array_keys(array_filter($counts)), array_filter($counts)));
        $vars = ['summary' => $summary, 'total' => count($headings), 'jumps' => implode(', ', array_keys($jumps))];
        return Scoring::createMetric(
            'heading_hierarchy',
            Translator::t('seo.hhier.name'),
            count($headings),
            $headings ? $summary : Translator::t('seo.hhier.display.none'),
            null,
            Translator::t("seo.hhier.desc.$state", $vars),
            $state === 'ok' ? '' : Translator::t('seo.hhier.recommend'),
            Translator::t('seo.hhier.solution'),
            [
                'counts' => $counts, 'skipsLevel' => $jumps !== [],
                'headings' => array_map(fn($h) => ['level' => $h['level'], 'tag' => 'H' . $h['level'], 'text' => mb_substr($h['text'], 0, 100)], array_slice($headings, 0, 30)),
            ]
        );
    }

    /**
     * alt="" es lo correcto en una imagen decorativa. Solo falta el alt cuando
     * no está escrito, y no cuentan los píxeles de medición ni los <noscript>.
     */
    public function checkImagesAlt(): array {
        $total = $lazy = 0;
        $missing = [];
        foreach ($this->parser->getImages() as $img) {
            $tiny = is_numeric($img['width']) && $img['width'] <= 3 || is_numeric($img['height']) && $img['height'] <= 3;
            if ($img['inNoscript'] || $tiny) continue;
            $total++;
            if ($img['loading'] === 'lazy' || $img['dataSrc'] !== '') $lazy++;
            if (!$img['hasAlt']) {
                $src = $img['dataSrc'] !== '' ? $img['dataSrc'] : $img['src'];
                $missing[] = str_starts_with($src, 'data:') ? 'data:' : (PageLoader::toUtf8(rawurldecode(basename((string) parse_url($src, PHP_URL_PATH))), '') ?: $src);
            }
        }
        $withAlt = $total - count($missing);
        $percent = $total > 0 ? (int) floor($withAlt / $total * 100) : 100;
        $state = $total === 0 ? 'none' : ($missing ? 'missing' : 'ok');
        $vars = ['withAlt' => $withAlt, 'total' => $total, 'percent' => $percent, 'count' => count($missing), 'sample' => implode(', ', array_slice(array_unique($missing), 0, 5))];
        return Scoring::createMetric(
            'images_alt',
            Translator::t('seo.imgalt.name'),
            $withAlt,
            Translator::t($total === 0 ? 'seo.imgalt.display.none' : 'seo.imgalt.display', $vars),
            match (true) { $total === 0 => null, $percent >= 95 => 100, $percent >= 80 => 85, $percent >= 50 => 70, default => 55 },
            Translator::t("seo.imgalt.desc.$state", $vars),
            $missing ? Translator::t('seo.imgalt.recommend', $vars) : '',
            Translator::t('seo.imgalt.solution'),
            ['total' => $total, 'withAlt' => $withAlt, 'withoutAlt' => count($missing), 'lazyLoaded' => $lazy, 'missingExamples' => array_slice($missing, 0, 10)]
        );
    }

    /** Sugerencia que solo aparece si hay alguno: no hay un máximo oficial. */
    public function checkOversizedAlt(): ?array {
        $oversized = [];
        foreach ($this->parser->getImages() as $img) {
            $length = mb_strlen($img['alt']);
            if ($length <= 200 || $img['inNoscript']) continue;
            $oversized[] = ['file' => basename((string) parse_url($img['dataSrc'] ?: $img['src'], PHP_URL_PATH)), 'altLength' => $length, 'altPreview' => mb_substr($img['alt'], 0, 60) . '…'];
        }
        if (!$oversized) return null;
        $vars = ['count' => count($oversized)];
        return Scoring::createMetric(
            'oversized_alt',
            Translator::t('seo.alt_over.name'),
            count($oversized),
            Translator::t('seo.alt_over.display', $vars),
            null,
            Translator::t('seo.alt_over.desc', $vars),
            Translator::t('seo.alt_over.recommend'),
            Translator::t('seo.alt_over.solution'),
            ['oversized' => array_slice($oversized, 0, 10)]
        );
    }

    /** Los navegadores y Google también buscan /favicon.ico aunque la página no lo declare. */
    public function checkFavicon(): array {
        $found = $this->parser->getLinkByRel('icon') ?? $this->parser->getLinkByRel('apple-touch-icon');
        $state = $found !== null && $found !== '' ? 'ok' : null;
        if ($state === null) {
            $response = Fetcher::get("{$this->origin}/favicon.ico", 6, true, 0);
            $isFile = $response['statusCode'] === 200 && $response['body'] !== '' && !str_contains(strtolower($response['headers']['content-type'] ?? ''), 'html') && !preg_match('/^\s*</', $response['body']);
            $state = $isFile ? 'ok' : (in_array($response['statusCode'], [200, 404, 410], true) ? 'none' : 'unknown');
        }
        return Scoring::createMetric(
            'favicon',
            Translator::t('seo.favicon.name'),
            $state === 'unknown' ? null : $state === 'ok',
            Translator::t("seo.favicon.display.$state"),
            ['ok' => 100, 'none' => 75, 'unknown' => null][$state],
            Translator::t("seo.favicon.desc.$state"),
            $state === 'none' ? Translator::t('seo.favicon.recommend') : '',
            Translator::t('seo.favicon.solution')
        );
    }

    public function checkLanguage(): array {
        $lang = $this->parser->getHtmlLang();
        $state = $lang === null ? 'none' : 'ok';
        return Scoring::createMetric(
            'language',
            Translator::t('seo.lang.name'),
            $lang !== null,
            $lang ?? Translator::t('seo.lang.display.none'),
            $lang !== null ? 100 : 70,
            Translator::t("seo.lang.desc.$state", ['lang' => $lang ?? '']),
            $lang !== null ? '' : Translator::t('seo.lang.recommend'),
            Translator::t('seo.lang.solution')
        );
    }

    /** No hay un mínimo oficial: solo se avisa si la página casi no tiene texto que leer. */
    public function checkContent(): array {
        $count = HtmlParser::countWords($this->text());
        $state = $count < 100 ? 'scarce' : ($count < 250 ? 'short' : 'ok');
        return Scoring::createMetric(
            'content_length',
            Translator::t('seo.content.name'),
            $count,
            Translator::t('seo.content.display', ['count' => $count]),
            ['scarce' => 60, 'short' => 82, 'ok' => 100][$state],
            Translator::t("seo.content.desc.$state", ['count' => $count]),
            $state === 'ok' ? '' : Translator::t('seo.content.recommend'),
            Translator::t('seo.content.solution'),
            ['wordCount' => $count]
        );
    }

    /** Informativo: la "densidad" no es un factor de Google. Muestra de qué parece hablar la página. */
    public function checkKeywords(): ?array {
        // Con más texto el resultado es el mismo y la memoria crece demasiado.
        preg_match_all('/\p{L}{4,}/u', mb_strtolower(mb_substr($this->text(), 0, 80000)), $m);
        $words = $m[0];
        if (count($words) < 20) return null;

        $stop = array_flip(self::STOPWORDS);
        $single = $pairs = [];
        foreach ($words as $i => $word) {
            if (isset($stop[$word])) continue;
            $single[$word] = ($single[$word] ?? 0) + 1;
            $next = $words[$i + 1] ?? null;
            if ($next !== null && !isset($stop[$next])) $pairs["$word $next"] = ($pairs["$word $next"] ?? 0) + 1;
        }
        arsort($single);
        arsort($pairs);
        $single = array_slice($single, 0, 10, true);
        $pairs = array_slice(array_filter($pairs, fn($n) => $n > 1), 0, 6, true);
        if (!$single) return null;
        $first = (string) array_key_first($single);
        return Scoring::createMetric(
            'keyword_density',
            Translator::t('seo.kw.name'),
            $first,
            implode(', ', array_slice(array_keys($single), 0, 4)),
            null,
            Translator::t('seo.kw.desc', ['words' => implode(', ', array_slice(array_keys($single), 0, 5))]),
            '',
            Translator::t('seo.kw.solution'),
            ['topWords' => $single, 'topPhrases' => $pairs]
        );
    }

    private function text(): string {
        return $this->text ??= $this->parser->getTextContent();
    }
}
