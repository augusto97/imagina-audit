<?php
/**
 * Descarga la página a auditar y decide si se puede auditar.
 *
 * Un informe solo tiene sentido si lo descargado es la página del cliente. Si
 * el sitio devolvió un error, un captcha o el aviso de un firewall, el scan se
 * aborta con un mensaje claro: antes se auditaba esa pantalla y el prospecto
 * recibía un informe lleno de problemas que no tiene.
 */

class PageLoader {
    private const TIMEOUT = 15;

    /**
     * @return array Resultado de Fetcher para una página HTML real
     * @throws RuntimeException con un mensaje apto para mostrar al usuario
     */
    public static function load(string $url): array {
        $page = self::fetch($url);
        $status = $page['statusCode'];

        if ($status === 0) {
            throw new RuntimeException(match ($page['error']) {
                CURLE_OPERATION_TIMEDOUT => Translator::t('scan.error.timeout', ['seconds' => self::TIMEOUT]),
                CURLE_FILESIZE_EXCEEDED => Translator::t('scan.error.too_large'),
                CURLE_SSL_CONNECT_ERROR => Translator::t('scan.error.tls'),
                default => Translator::t('scan.error.unreachable'),
            });
        }

        $blocker = self::blockedBy($status, $page['headers'], $page['body']);
        if ($blocker !== null) {
            throw new RuntimeException(Translator::t('scan.error.blocked', ['code' => $status, 'provider' => $blocker]));
        }
        if ($status < 200 || $status > 299) {
            $key = match (true) {
                in_array($status, [401, 403, 406, 429], true) => 'scan.error.denied',
                $status === 404 || $status === 410 => 'scan.error.not_found',
                $status >= 500 => 'scan.error.server',
                default => 'scan.error.status',
            };
            throw new RuntimeException(Translator::t($key, ['code' => $status]));
        }
        if (trim($page['body']) === '') {
            throw new RuntimeException(Translator::t('scan.error.empty'));
        }
        $type = strtolower(trim(explode(';', $page['headers']['content-type'] ?? '')[0]));
        $isHtml = str_contains($type, 'html') || preg_match('/<(?:!doctype\s+html|html|head|body)\b/i', substr($page['body'], 0, 20000));
        if (!$isHtml) {
            throw new RuntimeException(Translator::t('scan.error.not_html', ['type' => $type !== '' ? $type : '?']));
        }

        $page['body'] = HtmlParser::tame(self::toUtf8($page['body'], $page['headers']['content-type'] ?? ''));
        return $page;
    }

    /**
     * Pasa la página a UTF-8. Con otra codificación los acentos salían rotos en
     * el informe y el resultado no se podía guardar como JSON.
     */
    public static function toUtf8(string $html, string $contentType): string {
        if (mb_check_encoding($html, 'UTF-8')) return $html;
        $declared = preg_match('/charset\s*=\s*["\']?([\w\-]+)/i', $contentType . ' ' . substr($html, 0, 4096), $m) ? $m[1] : '';
        $known = array_map('strtolower', mb_list_encodings());
        // ISO-8859-1 en la web es en la práctica Windows-1252.
        $from = strcasecmp($declared, 'utf-8') === 0 ? 'UTF-8'
            : (in_array(strtolower($declared), $known, true) && strcasecmp($declared, 'iso-8859-1') !== 0 ? $declared : 'Windows-1252');
        return mb_convert_encoding($html, 'UTF-8', $from);
    }

    /** Descarga con dos segundas oportunidades: certificado inválido y error pasajero. */
    private static function fetch(string $url): array {
        $page = Fetcher::get($url, self::TIMEOUT, true, 1);

        // Certificado vencido o mal instalado: es justo lo que hay que
        // informar, así que se vuelve a pedir sin verificarlo. Solo para el
        // sitio auditado (él mismo o su www), nunca para otro dominio al que redirija.
        for ($i = 0; $i < 2 && Fetcher::isCertificateError($page); $i++) {
            $host = (string) parse_url($page['finalUrl'], PHP_URL_HOST);
            if (!DomainName::sameSite($host, (string) parse_url($url, PHP_URL_HOST))) break;
            Fetcher::allowInvalidCertificate($host, $page['errorMessage']);
            $page = Fetcher::get($url, self::TIMEOUT, true, 1);
        }

        if (in_array($page['statusCode'], [502, 503, 504], true) && self::blockedBy($page['statusCode'], $page['headers'], $page['body']) === null) {
            if (!Fetcher::isFaked()) sleep(2);
            Fetcher::forgetUrl($url);
            $page = Fetcher::get($url, self::TIMEOUT, true, 0);
        }
        return $page;
    }

    /**
     * Nombre del servicio que bloqueó el scan, o null si la página es real.
     *
     * En respuestas 200 se exige además que la página casi no tenga texto: un
     * artículo que habla de Cloudflare o un sitio que carga el script de un
     * firewall no están bloqueados.
     */
    public static function blockedBy(int $status, array $headers, string $html): ?string {
        if (isset($headers['cf-mitigated']) || isset($headers['cf-chl-bypass'])) return 'Cloudflare';
        if (isset($headers['x-amzn-waf-action'])) return 'AWS WAF';

        $signatures = [
            'Cloudflare' => '#_cf_chl_opt|cf-browser-verification|cf-im-under-attack|challenge-platform/h/\w+/orchestrate|<title>\s*(?:just a moment|attention required! \| cloudflare|un momento)#i',
            'Sucuri' => '#sucuri website firewall|sucuri_cloudproxy_js#i',
            'SiteGround' => '#/\.well-known/(?:sg)?captcha/|<title>\s*robot challenge screen#i',
            'Imperva' => '#<iframe[^>]+_Incapsula_Resource|Incapsula incident ID#i',
            'Wordfence' => '#generated by wordfence|your access to this (?:site|service) has been (?:temporarily )?limited#i',
            'Imunify360' => '#imunify360|<title>\s*one moment, please#i',
            'DataDome' => '#captcha-delivery\.com#i',
            'HUMAN' => '#id=["\']px-captcha["\']|<title>\s*access to this page has been denied#i',
            'AWS WAF' => '#awsWafCookieDomainList|window\.gokuProps#i',
            'Akamai' => '#errors\.edgesuite\.net|sec-if-cpt-container#i',
            'Vercel' => '#<title>\s*vercel security checkpoint#i',
            'DDoS-Guard' => '#<title>\s*ddos-guard#i',
            'firewall' => '#<title>[^<]*(?:access denied|acceso denegado|request rejected|bot verification|human verification|are you (?:a )?(?:human|robot)|security check|checking your browser|pardon our interruption|web application firewall|mod_?security)#i',
        ];
        foreach ($signatures as $name => $pattern) {
            if (!preg_match($pattern, $html)) continue;
            if ($status >= 400) return $name;
            $text = (new HtmlParser())->loadHtml($html)->getTextContent();
            return mb_strlen($text) < 1200 ? $name : null;
        }
        return null;
    }

    /**
     * ¿El servidor responde 200 a direcciones que no existen? En ese caso
     * un 200 no prueba que un archivo exista y cada check debe mirar el contenido.
     */
    public static function detectSoft404(string $origin): array {
        $probe = Fetcher::get(self::missingUrl($origin), 6, false, 0, 65536);
        $status = $probe['statusCode'];
        return [
            'active' => $status >= 200 && $status < 300,
            'status' => $status,
            'location' => $probe['headers']['location'] ?? '',
        ];
    }

    /** Dirección inventada, la misma durante todo el proceso para reutilizar la respuesta. */
    public static function missingUrl(string $origin): string {
        static $token = null;
        $token ??= bin2hex(random_bytes(6));
        return "$origin/pagina-inexistente-$token";
    }
}
