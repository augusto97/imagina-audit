<?php
/**
 * Cabeceras HTTP de protección, versiones de software expuestas y SRI.
 */

class SecurityHeadersChecker {
    /** CDN públicos donde una versión fija permite comprobar la integridad. */
    private const PUBLIC_CDNS = 'cdn\.jsdelivr\.net|cdnjs\.cloudflare\.com|unpkg\.com|code\.jquery\.com|(?:maxcdn|stackpath|netdna)\.bootstrapcdn\.com';

    public function __construct(private array $headers, private string $html) {}

    public function checkSecurityHeaders(): array {
        $csp = strtolower($this->headers['content-security-policy'] ?? '');
        $hsts = $this->headers['strict-transport-security'] ?? '';
        $maxAge = preg_match('/max-age\s*=\s*"?(\d+)/i', $hsts, $m) ? (int) $m[1] : 0;

        // Peso de cada protección. X-XSS-Protection no está: los navegadores lo
        // retiraron. La precarga de HSTS tampoco: es una decisión, no un fallo.
        $checks = [
            'Strict-Transport-Security' => [30, $maxAge >= 15552000 ? 1.0 : ($maxAge > 0 ? 0.5 : 0.0)],
            'X-Frame-Options' => [25, isset($this->headers['x-frame-options']) || str_contains($csp, 'frame-ancestors') ? 1.0 : 0.0],
            'X-Content-Type-Options' => [20, isset($this->headers['x-content-type-options']) ? 1.0 : 0.0],
            'Referrer-Policy' => [10, isset($this->headers['referrer-policy']) ? 1.0 : 0.0],
            'Content-Security-Policy' => [10, $csp !== '' ? 1.0 : 0.0],
            'Permissions-Policy' => [5, isset($this->headers['permissions-policy']) ? 1.0 : 0.0],
        ];
        $points = 0.0;
        $present = $missing = [];
        foreach ($checks as $name => [$weight, $value]) {
            $points += $weight * $value;
            if ($value > 0) $present[] = $name;
            else $missing[] = $name;
        }

        // Son una segunda capa: que falten es mejorable, no un daño demostrado.
        $score = (int) round(50 + $points / 2);
        $state = !$missing ? 'ok' : ($present ? 'partial' : 'none');
        $vars = ['present' => count($present), 'total' => count($checks), 'missing' => implode(', ', $missing)];
        return Scoring::createMetric(
            'security_headers',
            Translator::t('security.headers.name'),
            count($present),
            Translator::t('security.headers.display', $vars),
            $score,
            Translator::t("security.headers.desc.$state", $vars),
            $missing ? Translator::t('security.headers.recommend', $vars) : '',
            Translator::t('security.headers.solution'),
            ['present' => $present, 'missing' => $missing]
        );
    }

    /** Solo cuenta si revela la versión: "Server: nginx" no le sirve a nadie. */
    public function checkExposedHeaders(): array {
        $exposed = [];
        foreach (['server' => 'Server', 'x-powered-by' => 'X-Powered-By', 'x-aspnet-version' => 'X-AspNet-Version', 'x-aspnetmvc-version' => 'X-AspNetMvc-Version'] as $key => $label) {
            $value = $this->headers[$key] ?? '';
            if (preg_match('/\d+\.\d+/', $value)) $exposed[] = "$label: $value";
        }
        $vars = ['list' => implode('; ', $exposed)];
        $state = $exposed ? 'exposed' : 'ok';
        return Scoring::createMetric(
            'exposed_headers',
            Translator::t('security.exposed.name'),
            count($exposed),
            Translator::t("security.exposed.display.$state", $vars),
            $exposed ? 78 : 100,
            Translator::t("security.exposed.desc.$state", $vars),
            $exposed ? Translator::t('security.exposed.recommend') : '',
            Translator::t('security.exposed.solution'),
            ['exposed' => $exposed]
        );
    }

    /**
     * Sugerencia, y solo donde es posible: librerías con versión fija en CDN
     * públicos. En Google Tag Manager, píxeles o chats el archivo cambia y el
     * hash los rompería.
     */
    public function checkSubresourceIntegrity(): ?array {
        preg_match_all('#<script\b[^>]*\bsrc=["\'](?:https?:)?//(' . self::PUBLIC_CDNS . ')/([^"\']+)["\'][^>]*>#i', $this->html, $m, PREG_SET_ORDER);
        $without = [];
        foreach ($m as [$tag, $host, $path]) {
            if (preg_match('/\d+\.\d+\.\d+/', $path) && stripos($tag, 'integrity=') === false) $without[] = "$host/$path";
        }
        if (!$without) return null;
        $vars = ['count' => count($without)];
        return Scoring::createMetric(
            'sri',
            Translator::t('security.sri.name'),
            count($without),
            Translator::t('security.sri.display', $vars),
            null,
            Translator::t('security.sri.desc', $vars),
            Translator::t('security.sri.recommend'),
            Translator::t('security.sri.solution'),
            ['withoutIntegrity' => array_slice($without, 0, 5)]
        );
    }
}
