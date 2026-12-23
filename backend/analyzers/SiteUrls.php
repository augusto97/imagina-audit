<?php
/**
 * Direcciones base del sitio auditado.
 *
 * El cliente puede escribir https://sitio.com/blog/articulo. robots.txt vive en
 * la raíz del dominio, wp-login.php donde esté instalado WordPress y la REST
 * API en la portada de WordPress: tres bases que pueden ser distintas. Antes
 * todo se pedía a partir de la URL escrita y daba 404 en cualquier subpágina.
 */

class SiteUrls {
    private static array $memo = [];

    private function __construct(
        /** Raíz del dominio, sin barra final: robots.txt, .env, sitemap */
        public string $origin,
        /** Portada de WordPress: feed, ?author=1 */
        public string $wpHome,
        /** Carpeta de los archivos de WordPress: wp-admin, xmlrpc.php */
        public string $wpSite,
        /** Prefijo de la REST API; puede ser "…/?rest_route=/" */
        private string $restBase,
        /** Señales fuertes de que la página la genera WordPress */
        public bool $hasWordPressMarkup,
        /** HTML con las barras de JSON ("\/") normalizadas */
        public string $html
    ) {}

    /** @param array $headers Headers de la portada (la REST API también se anuncia ahí) */
    public static function detect(string $url, string $html, array $headers = []): self {
        $key = md5($url . "\0" . $html . "\0" . ($headers['link'] ?? ''));
        // Solo se conserva el último: cada scan trabaja con una única página.
        return self::$memo[$key] ?? (self::$memo = [$key => self::build($url, $html, $headers)])[$key];
    }

    /** URL de un endpoint de la REST API ("wp/v2/users"). */
    public function rest(string $endpoint = ''): string {
        return $this->restBase . $endpoint;
    }

    private static function build(string $url, string $html, array $headers): self {
        $parts = parse_url($url) ?: [];
        $host = strtolower($parts['host'] ?? '');
        $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $html = str_replace('\\/', '/', $html);

        // Base de una URL encontrada en la página, si es de este mismo host.
        $own = function (string $candidate) use ($origin, $host): ?string {
            $candidate = rtrim(html_entity_decode($candidate), '/');
            if ($candidate === '' || $candidate[0] === '/' && !str_starts_with($candidate, '//')) return $origin . $candidate;
            $candidateHost = strtolower((string) parse_url(str_starts_with($candidate, '//') ? "https:$candidate" : $candidate, PHP_URL_HOST));
            $sameHost = preg_replace('/^www\./', '', $candidateHost) === preg_replace('/^www\./', '', $host);
            return $sameHost ? $origin . rtrim((string) parse_url($candidate, PHP_URL_PATH), '/') : null;
        };

        $wpSite = null;
        $strong = false;

        // 1. RSD: WordPress anuncia ahí su xmlrpc.php exacto.
        if (preg_match('#<link[^>]+rel=["\']?EditURI["\']?\s[^>]*?href=["\']?([^"\'\s>]+)/xmlrpc\.php#i', $html, $m)) {
            $strong = true;
            $wpSite = $own($m[1]);
        }

        // 2. Archivos del núcleo, temas y plugins cargados por la página.
        $pattern = '#((?:(?:https?:)?//[a-z0-9.\-:]+)?(?:/[\w.~%\-]+)*?)/wp-(?:includes/(?:js|css|blocks|fonts|images)|content/(?:themes|plugins|mu-plugins))/#i';
        if (preg_match_all($pattern, $html, $m)) {
            // Una hoja de estilos o un script de WordPress en la página basta,
            // aunque se sirva desde un CDN de otro dominio.
            $strong = $strong || (bool) preg_match('#<(?:link|script)\b[^>]*/wp-(?:includes|content/(?:themes|plugins|mu-plugins))/#i', $html);
            foreach (array_unique($m[1]) as $candidate) {
                if ($wpSite !== null) break;
                $base = $own($candidate);
                if ($base !== null) {
                    $strong = true;
                    $wpSite = $base;
                }
            }
        }
        $wpSite ??= $origin;

        // 3. REST API: etiqueta <link> o header Link.
        $rest = null;
        if (preg_match('#<link[^>]+rel=["\']?https://api\.w\.org/["\']?\s[^>]*?href=["\']?([^"\'\s>]+)#i', $html, $m)
            || preg_match('#<([^>]+)>;\s*rel="https://api\.w\.org/"#i', $headers['link'] ?? '', $m)) {
            $strong = true;
            $rest = html_entity_decode($m[1]);
        }
        $wpHome = null;
        if ($rest !== null) {
            $wpHome = $own((string) preg_replace('#(?:/index\.php)?(?:/wp-json/?|/?\?rest_route=/?)$#', '', $rest));
        }
        if ($wpHome === null) {
            $rest = null;
            $wpHome = $wpSite;
        }

        return new self(
            $origin,
            $wpHome,
            $wpSite,
            $rest !== null ? (str_contains($rest, '?') ? $rest : rtrim($rest, '/') . '/') : "$wpHome/wp-json/",
            $strong,
            $html
        );
    }
}
