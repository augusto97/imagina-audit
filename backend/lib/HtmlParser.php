<?php
/**
 * Wrapper sobre DOMDocument para parsing HTML robusto
 * Suprime errores de parsing y ofrece métodos auxiliares
 */

class HtmlParser {
    private ?DOMDocument $dom = null;
    private string $rawHtml = '';

    /**
     * Carga HTML suprimiendo errores de parsing
     */
    public function loadHtml(string $html): self {
        $this->rawHtml = $html;
        $this->dom = new DOMDocument();

        // Suprimir errores de HTML mal formado
        $prev = libxml_use_internal_errors(true);
        $this->dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return $this;
    }

    /** Documento ya interpretado, para consultas XPath. */
    public function dom(): DOMDocument {
        return $this->dom ??= new DOMDocument();
    }

    /**
     * Obtiene contenido de una meta tag por name o property
     */
    public function getMeta(string $name): ?string {
        if ($this->dom === null) return null;

        $empty = null;
        $metas = $this->dom->getElementsByTagName('meta');
        for ($i = 0; $i < $metas->length; $i++) {
            $meta = $metas->item($i);
            if ($meta === null) continue;

            $metaName = $meta->getAttribute('name');
            $metaProperty = $meta->getAttribute('property');
            $metaHttpEquiv = $meta->getAttribute('http-equiv');

            if (
                strtolower($metaName) === strtolower($name) ||
                strtolower($metaProperty) === strtolower($name) ||
                strtolower($metaHttpEquiv) === strtolower($name)
            ) {
                // Si hay varias, vale la primera con contenido: un tema que deja
                // la etiqueta vacía no anula la que escribe el plugin de SEO.
                if (trim($meta->getAttribute('content')) !== '') return $meta->getAttribute('content');
                $empty = '';
            }
        }
        return $empty;
    }

    /** Todas las meta con ese name, property o http-equiv. */
    public function getMetaAll(string $name): array {
        $values = [];
        foreach ($this->dom?->getElementsByTagName('meta') ?? [] as $meta) {
            foreach (['name', 'property', 'http-equiv'] as $attribute) {
                if (strcasecmp($meta->getAttribute($attribute), $name) === 0) {
                    $values[] = $meta->getAttribute('content');
                    break;
                }
            }
        }
        return $values;
    }

    /**
     * Obtiene el contenido de <title>
     */
    public function getTitle(): ?string {
        if ($this->dom === null) return null;

        foreach ($this->dom->getElementsByTagName('title') as $title) {
            // Los iconos SVG también llevan <title>: no es el de la página.
            for ($node = $title->parentNode; $node !== null; $node = $node->parentNode) {
                if (strtolower($node->nodeName) === 'svg') continue 2;
            }
            return trim($title->textContent);
        }
        return null;
    }

    /**
     * Retorna array de todos los headings con su nivel
     */
    public function getHeadings(): array {
        if ($this->dom === null) return [];

        // En el orden del documento: agruparlos por nivel hacía imposible saber
        // si la jerarquía salta de un h2 a un h4.
        $headings = [];
        $nodes = (new DOMXPath($this->dom))->query('//h1|//h2|//h3|//h4|//h5|//h6');
        foreach ($nodes ?: [] as $item) {
            $tag = strtolower($item->nodeName);
            $text = trim(preg_replace('/\s+/u', ' ', $item->textContent) ?? $item->textContent);
            if ($text === '') {
                // Un logo con alt dentro del h1 es un encabezado con texto.
                foreach ($item->getElementsByTagName('img') as $img) $text = trim("$text " . $img->getAttribute('alt'));
            }
            $headings[] = ['level' => (int) $tag[1], 'tag' => $tag, 'text' => $text];
        }

        return $headings;
    }

    /**
     * Retorna array de todas las imágenes con src y alt
     */
    public function getImages(): array {
        if ($this->dom === null) return [];

        $images = [];
        foreach ($this->dom->getElementsByTagName('img') as $img) {
            $inNoscript = false;
            for ($node = $img->parentNode; $node !== null; $node = $node->parentNode) {
                if (strtolower($node->nodeName) === 'noscript') { $inNoscript = true; break; }
            }
            $images[] = [
                'src' => $img->getAttribute('src'),
                'alt' => $img->getAttribute('alt'),
                'loading' => $img->getAttribute('loading'),
                'srcset' => $img->getAttribute('srcset') ?: $img->getAttribute('data-srcset'),
                'dataSrc' => $img->getAttribute('data-src') ?: $img->getAttribute('data-lazy-src'),
                'width' => $img->getAttribute('width'),
                'height' => $img->getAttribute('height'),
                // alt="" es correcto en imágenes decorativas; lo que falla es que no exista.
                'hasAlt' => $img->hasAttribute('alt')
                    || $img->getAttribute('aria-hidden') === 'true'
                    || in_array($img->getAttribute('role'), ['presentation', 'none'], true)
                    || $img->getAttribute('aria-label') !== '',
                'inNoscript' => $inNoscript,
            ];
        }

        return $images;
    }

    /**
     * Retorna array de todos los enlaces con href y texto
     */
    public function getLinks(): array {
        if ($this->dom === null) return [];

        $links = [];
        $tags = $this->dom->getElementsByTagName('a');
        for ($i = 0; $i < $tags->length; $i++) {
            $link = $tags->item($i);
            if ($link === null) continue;
            $href = $link->getAttribute('href');
            if (!empty($href)) {
                $links[] = [
                    'href' => $href,
                    'text' => trim($link->textContent),
                    'rel' => $link->getAttribute('rel'),
                    'target' => $link->getAttribute('target'),
                ];
            }
        }

        return $links;
    }

    /**
     * Retorna array de todos los scripts con src
     */
    public function getScripts(): array {
        if ($this->dom === null) return [];

        $scripts = [];
        $tags = $this->dom->getElementsByTagName('script');
        for ($i = 0; $i < $tags->length; $i++) {
            $script = $tags->item($i);
            if ($script === null) continue;
            $scripts[] = [
                'src' => $script->getAttribute('src'),
                'type' => $script->getAttribute('type'),
                'inline' => empty($script->getAttribute('src')) ? $script->textContent : '',
            ];
        }

        return $scripts;
    }

    /**
     * Retorna array de todos los links CSS
     */
    public function getStylesheets(): array {
        if ($this->dom === null) return [];

        $styles = [];
        $tags = $this->dom->getElementsByTagName('link');
        for ($i = 0; $i < $tags->length; $i++) {
            $link = $tags->item($i);
            if ($link === null) continue;
            $rel = strtolower($link->getAttribute('rel'));
            if (in_array('stylesheet', preg_split('/\s+/', $rel), true) && $link->getAttribute('href') !== '') {
                $styles[] = [
                    'href' => $link->getAttribute('href'),
                ];
            }
        }

        return $styles;
    }

    /**
     * Busca elementos link por rel
     */
    public function getLinkByRel(string $rel): ?string {
        if ($this->dom === null) return null;

        $tags = $this->dom->getElementsByTagName('link');
        for ($i = 0; $i < $tags->length; $i++) {
            $link = $tags->item($i);
            if ($link === null) continue;
            // rel admite varios valores: rel="shortcut icon", rel="preload stylesheet".
            $value = strtolower(trim($link->getAttribute('rel')));
            if ($value === strtolower($rel) || in_array(strtolower($rel), preg_split('/\s+/', $value), true)) {
                return $link->getAttribute('href');
            }
        }
        return null;
    }

    /**
     * Obtiene el atributo lang del tag html
     */
    public function getHtmlLang(): ?string {
        if ($this->dom === null) return null;

        $html = $this->dom->getElementsByTagName('html');
        if ($html->length > 0) {
            $item = $html->item(0);
            $lang = $item ? $item->getAttribute('lang') : '';
            return !empty($lang) ? $lang : null;
        }
        return null;
    }

    /**
     * Obtiene el atributo viewport del meta
     */
    public function getViewport(): ?string {
        return $this->getMeta('viewport');
    }

    /**
     * Busca formularios en el HTML
     */
    public function getForms(): array {
        if ($this->dom === null) return [];

        $forms = [];
        $tags = $this->dom->getElementsByTagName('form');
        for ($i = 0; $i < $tags->length; $i++) {
            $form = $tags->item($i);
            if ($form === null) continue;
            $forms[] = [
                'action' => $form->getAttribute('action'),
                'method' => $form->getAttribute('method'),
                'class' => $form->getAttribute('class'),
                'id' => $form->getAttribute('id'),
            ];
        }

        return $forms;
    }

    /**
     * Busca datos estructurados JSON-LD
     */
    public function getJsonLd(): array {
        if ($this->dom === null) return [];

        $results = [];
        $scripts = $this->dom->getElementsByTagName('script');
        for ($i = 0; $i < $scripts->length; $i++) {
            $script = $scripts->item($i);
            if ($script === null) continue;
            if (strtolower(trim($script->getAttribute('type'))) === 'application/ld+json') {
                $data = json_decode(trim(preg_replace('/^\s*(?:<!--|\/\*<!\[CDATA\[\*\/)|(?:-->|\/\*\]\]>\*\/)\s*$/', '', $script->textContent) ?? ''), true);
                if ($data !== null) {
                    $results[] = $data;
                }
            }
        }

        return $results;
    }

    /**
     * Obtiene el texto visible del body (sin scripts ni estilos).
     *
     * IMPORTANTE: usa DOM walking en vez de regex con `.*?` + flag DOTALL.
     * La implementación regex anterior causaba catastrophic backtracking en
     * HTMLs grandes con muchos scripts inline (típico en WordPress moderno),
     * llegando a colgarse indefinidamente. Síntoma observado: audit se queda
     * "Verificando SEO" sin avanzar nunca.
     *
     * El walker es O(n) sobre los nodos del DOM, sin regex en HTML.
     */
    public function getTextContent(): string {
        if ($this->dom === null) return '';

        $bodyNodes = $this->dom->getElementsByTagName('body');
        $root = $bodyNodes->length > 0 ? $bodyNodes->item(0) : $this->dom->documentElement;
        if ($root === null) return '';

        $text = $this->extractVisibleText($root);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Normalizar whitespace — regex simple y segura (sin DOTALL, sin backtracking)
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    /**
     * Walker recursivo del DOM. Ignora scripts, estilos y noscript.
     * Usa una pila explícita para evitar stack overflow en DOMs profundos.
     */
    private function extractVisibleText(\DOMNode $root): string {
        $excluded = ['script' => true, 'style' => true, 'noscript' => true, 'template' => true];
        $out = '';
        $stack = [$root];

        while (!empty($stack)) {
            $node = array_pop($stack);
            if ($node === null) continue;

            if ($node->nodeType === XML_TEXT_NODE) {
                $out .= ' ' . $node->textContent;
                continue;
            }

            if ($node->nodeType === XML_ELEMENT_NODE) {
                if (isset($excluded[strtolower($node->nodeName)])) {
                    continue;
                }
            }

            // Empujar hijos en reverso para procesarlos en orden natural al pop()
            if ($node->hasChildNodes()) {
                $children = [];
                foreach ($node->childNodes as $child) $children[] = $child;
                for ($i = count($children) - 1; $i >= 0; $i--) {
                    $stack[] = $children[$i];
                }
            }
        }

        return $out;
    }

    /**
     * Cuenta palabras de texto visible
     */
    public function getWordCount(): int {
        return self::countWords($this->getTextContent());
    }

    /** Palabras de un texto en cualquier idioma (str_word_count parte "información" en dos). */
    public static function countWords(string $text): int {
        return (int) preg_match_all("/[\p{L}\p{N}]+(?:['’\-][\p{L}\p{N}]+)*/u", $text);
    }

    /**
     * Búsqueda por regex en el HTML crudo
     */
    public function findInHtml(string $pattern): array {
        $matches = [];
        preg_match_all($pattern, $this->rawHtml, $matches);
        return $matches[0] ?? [];
    }

    /**
     * Verifica si un patrón existe en el HTML
     */
    public function containsPattern(string $pattern): bool {
        return (bool) preg_match($pattern, $this->rawHtml);
    }

    /**
     * Busca un texto literal en el HTML
     */
    public function contains(string $text): bool {
        return str_contains($this->rawHtml, $text);
    }

    /**
     * Retorna el HTML crudo
     */
    public function getRawHtml(): string {
        return $this->rawHtml;
    }
}
