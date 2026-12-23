<?php
/**
 * Archivos que carga la página: hojas de estilo, scripts e imágenes, con su
 * dirección completa. Lo comparten los módulos para pedir cada uno una vez.
 */

class PageResources {
    private string $base;

    public function __construct(private string $url, private HtmlParser $parser) {
        // <base href> cambia el punto de partida de todas las rutas relativas.
        $base = $parser->containsPattern('/<base\s[^>]*href=/i') && preg_match('/<base\s[^>]*href=["\']?([^"\'\s>]+)/i', $parser->getRawHtml(), $m) ? $m[1] : '';
        $this->base = $base !== '' ? (self::absolute($url, $base) ?? $url) : $url;
    }

    /** Dirección completa de una ruta de la página, o null si no es descargable (data:, blob:…). */
    public static function absolute(string $base, string $path): ?string {
        $path = trim(preg_replace('/#.*$/', '', $path) ?? '');
        if ($path === '') return null;
        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $path)) return preg_match('#^https?://#i', $path) ? self::encode($path) : null;

        $b = parse_url($base);
        $scheme = $b['scheme'] ?? 'https';
        if (str_starts_with($path, '//')) return self::encode("$scheme:$path");
        $origin = "$scheme://" . ($b['host'] ?? '') . (isset($b['port']) ? ':' . $b['port'] : '');
        $basePath = $b['path'] ?? '/';
        if ($path[0] === '?') return self::encode($origin . $basePath . $path);
        if ($path[0] !== '/') $path = substr($basePath, 0, (int) strrpos($basePath, '/') + 1) . $path;

        // Resuelve "." y ".." sin tocar los parámetros.
        [$route, $query] = array_pad(explode('?', $path, 2), 2, null);
        $parts = [];
        foreach (explode('/', ltrim($route, '/')) as $part) {
            if ($part === '..') array_pop($parts);
            elseif ($part !== '.') $parts[] = $part;
        }
        return self::encode($origin . '/' . implode('/', $parts) . ($query !== null ? "?$query" : ''));
    }

    /** Espacios y tildes sin codificar son válidos en HTML pero no en una petición. */
    private static function encode(string $url): string {
        return preg_replace_callback('/[^\x21-\x7E]/', fn($m) => rawurlencode($m[0]), $url) ?? $url;
    }

    /** @return string[] Primeras hojas de estilo; las del propio sitio van antes. */
    public function stylesheets(int $max = 6): array {
        $urls = [];
        foreach ($this->parser->getStylesheets() as $style) {
            $url = self::absolute($this->base, $style['href']);
            if ($url !== null && !str_contains($url, 'fonts.googleapis.com')) $urls[$url] = $this->isOwn($url);
        }
        arsort($urls); // estable: respeta el orden de la página en cada grupo
        return array_slice(array_keys($urls), 0, $max);
    }

    /**
     * Muestra fija de recursos para comprobar que existen. Siempre la misma
     * para la misma página: con una al azar, dos informes seguidos se contradecían.
     *
     * @return array[] ['url' => completa, 'raw' => como está en la página, 'type' => image|script|style]
     */
    public function sample(int $max = 18): array {
        $groups = ['image' => [], 'script' => [], 'style' => []];
        foreach ($this->parser->getImages() as $img) {
            // Con carga diferida, src es un relleno y la imagen real está en data-src.
            $src = $img['dataSrc'] !== '' ? $img['dataSrc'] : $img['src'];
            if (!$img['inNoscript']) $groups['image'][] = $src;
        }
        foreach ($this->parser->getScripts() as $script) $groups['script'][] = $script['src'];
        foreach ($this->parser->getStylesheets() as $style) $groups['style'][] = $style['href'];

        $lists = [];
        foreach ($groups as $type => $sources) {
            $own = $other = [];
            foreach (array_unique($sources) as $raw) {
                $url = self::absolute($this->base, $raw);
                // /cdn-cgi/ lo inyecta Cloudflare y solo responde a navegadores.
                if ($url === null || str_contains($url, '/cdn-cgi/')) continue;
                $item = ['url' => $url, 'raw' => $raw, 'type' => $type];
                if ($this->isOwn($url)) $own[$url] = $item;
                else $other[$url] = $item;
            }
            $lists[] = array_values($own + $other);
        }

        // Uno de cada tipo por turno, para que 200 imágenes no tapen a los scripts.
        $sample = [];
        for ($i = 0, $longest = max(array_map('count', $lists)); $i < $longest; $i++) {
            foreach ($lists as $list) {
                if (isset($list[$i]) && count($sample) < $max) $sample[] = $list[$i];
            }
        }
        return $sample;
    }

    private function isOwn(string $url): bool {
        return DomainName::sameSite((string) parse_url($url, PHP_URL_HOST), (string) parse_url($this->url, PHP_URL_HOST));
    }
}
