<?php
/**
 * Transporte: certificado SSL, redirección a HTTPS, versiones de TLS, DNSSEC y
 * código fuente publicado por error.
 */

class SecurityTransportChecker {
    /** Contenido real de los archivos que delatan un repositorio publicado. */
    private const SOURCE_FILES = [
        '/.git/HEAD' => '#^(?:ref: refs/|[0-9a-f]{40}\s*$)#',
        '/.git/config' => '#^\s*\[core\]#m',
        '/.svn/wc.db' => '#^SQLite format 3#',
        '/.hg/requires' => '#^(?:revlogv1|dotencode|fncache|store)\s*$#m',
        '/.DS_Store' => '#^\x00\x00\x00\x01Bud1#',
    ];

    /** Los repositorios y copias se reconocen por sus primeros bytes. */
    public const SOURCE_BYTES = 1024;

    public function __construct(private SiteUrls $urls, private string $host, private bool $isWordPress = false) {}

    /** Direcciones que se piden junto al resto de la página (con redirecciones). */
    public static function requests(SiteUrls $urls): array {
        return [self::httpUrl($urls)];
    }

    /** Repositorios publicados: se piden al final porque algunos firewalls bloquean al verlos. */
    public static function sourceUrls(SiteUrls $urls): array {
        $files = [];
        foreach (array_keys(self::SOURCE_FILES) as $path) $files[$path] = $urls->origin . $path;
        return $files;
    }

    public static function fetchSource(SiteUrls $urls): array {
        return Fetcher::multiGet(self::sourceUrls($urls), 5, false, self::SOURCE_BYTES);
    }

    private static function httpUrl(SiteUrls $urls): string {
        return 'http://' . parse_url($urls->origin, PHP_URL_HOST) . '/';
    }

    /**
     * Manda lo que diría un navegador: si la página cargó por HTTPS verificando
     * el certificado, es válido. Los datos del certificado son solo informativos.
     */
    public function checkSsl(): array {
        $error = Fetcher::certificateError($this->host);
        if ($error === null && str_starts_with($this->urls->origin, 'http://')) {
            $https = Fetcher::get("https://{$this->host}/", 8, true, 0);
            if (Fetcher::isCertificateError($https)) $error = $https['errorMessage'];
            elseif ($https['statusCode'] === 0) return $this->sslMetric('missing', 0);
        }

        $cert = Fetcher::getSslInfo($this->host);
        $vars = ['issuer' => $cert['issuer'] ?: '—', 'validTo' => $cert['validTo'] ?: '—', 'days' => $cert['daysUntilExpiry'], 'host' => $this->host, 'reason' => $error ?? ''];
        $details = $cert['found'] ? [
            'issuer' => $cert['issuer'], 'validFrom' => $cert['validFrom'], 'validTo' => $cert['validTo'],
            'daysRemaining' => $cert['daysUntilExpiry'], 'protocol' => $cert['protocol'],
        ] : [];
        if ($error !== null) {
            $state = self::certificateProblem($error);
            // Una cadena incompleta carga en muchos equipos y falla en otros.
            return $this->sslMetric($state, $state === 'chain' ? 55 : 0, $vars, $details + ['error' => $error]);
        }

        // Los certificados gratuitos se renuevan solos faltando unos 30 días:
        // solo preocupa que esté por vencer y siga sin renovarse.
        $lifetime = $cert['found'] ? (strtotime($cert['validTo']) - strtotime($cert['validFrom'])) / 86400 : 0;
        if ($cert['found'] && $lifetime > 30 && $cert['daysUntilExpiry'] <= 7) return $this->sslMetric('expiring', 65, $vars, $details);
        return $this->sslMetric($cert['found'] ? 'valid' : 'valid_basic', 100, $vars, $details);
    }

    /** Motivo del fallo a partir del mensaje de cURL/OpenSSL. */
    private static function certificateProblem(string $error): string {
        return match (true) {
            stripos($error, 'expired') !== false => 'expired',
            stripos($error, 'not yet valid') !== false => 'not_yet',
            stripos($error, 'self-signed') !== false || stripos($error, 'self signed') !== false => 'self_signed',
            stripos($error, 'subject name') !== false || stripos($error, 'does not match') !== false => 'wrong_host',
            stripos($error, 'unable to get local issuer') !== false || stripos($error, 'unable to verify the first') !== false => 'chain',
            default => 'invalid',
        };
    }

    private function sslMetric(string $state, int $score, array $vars = [], array $details = []): array {
        $ok = $score === 100;
        return Scoring::createMetric(
            'ssl_valid',
            Translator::t('security.ssl.name'),
            $ok || $state === 'expiring',
            // La fecha solo se dice si se pudo leer del certificado vencido.
            Translator::t('security.ssl.display.' . ($state === 'expired' && ($details['daysRemaining'] ?? 0) < 0 ? 'expired_on' : $state), $vars),
            $score,
            Translator::t("security.ssl.desc.$state", $vars),
            $ok ? '' : Translator::t($state === 'missing' ? 'security.ssl.recommend.install' : 'security.ssl.recommend.fix'),
            Translator::t('security.ssl.solution'),
            $details
        );
    }

    public function checkHttpsRedirect(): ?array {
        // Sin HTTPS no hay a dónde redirigir: ese problema ya lo cuenta ssl_valid.
        $https = str_starts_with($this->urls->origin, 'https://')
            || Fetcher::get("https://{$this->host}/", 8, true, 0)['statusCode'] > 0;
        if (!$https) return null;

        $response = Fetcher::get(self::httpUrl($this->urls), 8, true, 0);
        $redirects = str_starts_with($response['finalUrl'], 'https://');
        // Puerto 80 cerrado: nadie puede entrar sin cifrar.
        $state = $response['statusCode'] === 0 && !$redirects ? 'closed' : ($redirects ? 'ok' : 'missing');
        return Scoring::createMetric(
            'https_redirect',
            Translator::t('security.redirect.name'),
            $state !== 'missing',
            Translator::t("security.redirect.display.$state"),
            ['ok' => 100, 'closed' => null, 'missing' => 40][$state],
            Translator::t("security.redirect.desc.$state"),
            $state === 'missing' ? Translator::t('security.redirect.recommend') : '',
            Translator::t('security.redirect.solution')
        );
    }

    public function checkWeakTlsVersions(): array {
        $accepted = [];
        $unknown = false;
        foreach (['1.0', '1.1'] as $version) {
            $result = str_starts_with($this->urls->origin, 'https://') ? Fetcher::acceptsTlsVersion($this->host, $version) : null;
            if ($result === true) $accepted[] = "TLS $version";
            if ($result === null) $unknown = true;
        }
        $state = $accepted ? 'weak' : ($unknown ? 'unknown' : 'ok');
        $vars = ['list' => implode(', ', $accepted)];
        return Scoring::createMetric(
            'weak_tls',
            Translator::t('security.tls.name'),
            $state === 'unknown' ? null : count($accepted),
            Translator::t("security.tls.display.$state", $vars),
            ['weak' => 65, 'unknown' => null, 'ok' => 100][$state],
            Translator::t("security.tls.desc.$state", $vars),
            $accepted ? Translator::t('security.tls.recommend') : '',
            Translator::t('security.tls.solution'),
            ['weakVersions' => $accepted]
        );
    }

    /** Buena práctica poco extendida: se informa, no resta. */
    public function checkDnssec(): ?array {
        $domain = DomainName::registrable($this->host);
        if ($domain === null || DomainName::isHostedSubdomain($this->host)) return null;
        $signed = DnsLookup::hasDnssec($domain);
        $state = $signed === null ? 'unknown' : ($signed ? 'enabled' : 'disabled');
        return Scoring::createMetric(
            'dnssec',
            Translator::t('security.dnssec.name'),
            $signed,
            Translator::t("security.dnssec.display.$state"),
            null,
            Translator::t("security.dnssec.desc.$state", ['domain' => $domain]),
            $signed === false ? Translator::t('security.dnssec.recommend') : '',
            Translator::t('security.dnssec.solution')
        );
    }

    public function checkSourceCodeExposure(): array {
        $found = [];
        $responses = self::fetchSource($this->urls);
        $answered = Fetcher::conclusive(...array_values($responses));
        foreach ($responses as $path => $response) {
            if ($response['statusCode'] === 200 && preg_match(self::SOURCE_FILES[$path], $response['body'])) $found[] = $path;
        }
        // En WordPress el .env ya lo revisa "archivos sensibles".
        if (!$this->isWordPress) {
            $env = Fetcher::get($this->urls->origin . '/.env', 5, false, 0, 4096);
            if ($env['statusCode'] === 200 && WpExposureChecker::sensitiveKind('/.env', $env['body']) !== null) $found[] = '/.env';
        }

        // .DS_Store solo revela nombres de archivos; un repositorio, todo el código.
        $onlyNames = $found === ['/.DS_Store'];
        $state = $found ? ($onlyNames ? 'names' : 'exposed') : ($answered ? 'safe' : 'unknown');
        $vars = ['count' => count($found), 'list' => implode(', ', $found)];
        return Scoring::createMetric(
            'source_code_exposure',
            Translator::t('security.source.name'),
            count($found),
            Translator::t("security.source.display.$state", $vars),
            ['exposed' => 0, 'names' => 70, 'safe' => 100, 'unknown' => null][$state],
            Translator::t("security.source.desc.$state", $vars),
            $found ? Translator::t('security.source.recommend') : '',
            Translator::t('security.source.solution'),
            ['files' => $found]
        );
    }
}
