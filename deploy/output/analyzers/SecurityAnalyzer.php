<?php
/**
 * Analiza la seguridad del sitio.
 *
 * Orquestador delgado que delega en sub-checkers especializados:
 *   - SecurityTransportChecker     (certificado, HTTPS, TLS, DNSSEC, código fuente publicado)
 *   - SecurityHeadersChecker       (cabeceras de protección, versiones expuestas, SRI)
 *   - SecurityReputationChecker    (SPF, DMARC, Safe Browsing)
 *   - SecurityMalwareChecker       (spam y código inyectado en la página)
 *   - SecurityWpChecker            (carpetas y archivos de WordPress)
 *   - SecurityVulnerabilityChecker (CVE del núcleo, plugins y tema)
 */

class SecurityAnalyzer {
    /**
     * @param array $wpData Datos del WordPressDetector: isWordPress, plugins, theme, wpVersion
     */
    public function __construct(
        private string $url,
        private string $html,
        private array $headers,
        private array $wpData = []
    ) {}

    public function analyze(): array {
        $urls = SiteUrls::detect($this->url, $this->html, $this->headers);
        $host = (string) parse_url($this->url, PHP_URL_HOST);
        $isWordPress = $this->wpData['isWordPress'] ?? $urls->hasWordPressMarkup;

        $transport = new SecurityTransportChecker($urls, $host, $isWordPress);
        $headers = new SecurityHeadersChecker($this->headers, $urls->html);
        $reputation = new SecurityReputationChecker($this->url, $host);

        $metrics = [
            $transport->checkSsl(),
            $transport->checkHttpsRedirect(),
            $transport->checkWeakTlsVersions(),
            $transport->checkSourceCodeExposure(),
            (new SecurityMalwareChecker($urls->html, $host))->check(),
            $reputation->checkSafeBrowsing(),
            $headers->checkSecurityHeaders(),
            $headers->checkExposedHeaders(),
            $headers->checkSubresourceIntegrity(),
            $reputation->checkSpf(),
            $reputation->checkDmarc(),
            $transport->checkDnssec(),
        ];

        if ($isWordPress) {
            $wp = new SecurityWpChecker($urls, $this->headers, $this->wpData['plugins'] ?? []);
            $vulnerabilities = new SecurityVulnerabilityChecker($this->wpData);
            array_push(
                $metrics,
                $vulnerabilities->checkCore(),
                $vulnerabilities->checkPlugins(),
                $vulnerabilities->checkTheme(),
                $wp->checkInstallFiles(),
                $wp->checkDirectoryListing(),
                $wp->checkInfoFiles(),
                $wp->checkSecurityPlugin()
            );
        }

        return ModuleResult::build('security', 'shield', $metrics);
    }
}
