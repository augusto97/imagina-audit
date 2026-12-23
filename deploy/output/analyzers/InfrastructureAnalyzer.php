<?php
/**
 * Infraestructura: protocolo, versión de PHP, vencimiento del dominio, CDN,
 * servidor y hosting. El tiempo de respuesta y la compresión se miden en
 * rendimiento, y las versiones expuestas en seguridad.
 */

class InfrastructureAnalyzer {
    private string $host;

    public function __construct(string $url, private array $headers, private string $httpVersion) {
        $this->host = (string) parse_url($url, PHP_URL_HOST);
    }

    /** Consultas externas que se precargan. */
    public static function specs(string $host): array {
        $domain = DomainName::registrable($host);
        return array_filter([
            DomainRegistration::spec($host),
            SiteHosting::spec($host),
            $domain === null ? null : DnsLookup::spec($domain, 'NS'),
        ]);
    }

    public function analyze(): array {
        return ModuleResult::build('infrastructure', 'server', [
            $this->checkDomain(),
            $this->checkPhpVersion(),
            $this->checkProtocol(),
            $this->checkCdn(),
            $this->checkServer(),
            $this->checkHosting(),
        ]);
    }

    /**
     * Vencimiento del dominio: si se pasa, dejan de funcionar el sitio y el correo.
     * La mayoría se renueva sola, por eso estar cerca es un aviso y no un daño.
     */
    private function checkDomain(): ?array {
        if (DomainRegistration::spec($this->host) === null) return null;
        $info = DomainRegistration::lookup($this->host);
        $days = $info['daysUntilExpiry'] ?? null;
        $state = match (true) {
            (bool) array_intersect($info['status'] ?? [], ['redemption period', 'pending delete']) => 'lost',
            $days === null => 'unknown',
            $days < 0 => 'expired',
            $days <= 7 => 'urgent',
            $days <= 30 => 'soon',
            default => 'ok',
        };
        $vars = [
            'domain' => $info['domain'] ?? DomainName::registrable($this->host),
            'date' => $info['expiryDate'] ?? '—', 'days' => abs($days ?? 0), 'registrar' => $info['registrar'] ?? '—',
        ];
        $score = ['lost' => 5, 'expired' => 20, 'urgent' => 55, 'soon' => 70, 'ok' => 100, 'unknown' => null][$state];
        return Scoring::createMetric(
            'domain_expiry',
            Translator::t('infrastructure.domain.name'),
            $days,
            Translator::t("infrastructure.domain.display.$state", $vars),
            $score,
            Translator::t("infrastructure.domain.desc.$state", $vars),
            $score !== null && $score < 100 ? Translator::t('infrastructure.domain.recommend', $vars) : '',
            Translator::t('infrastructure.domain.solution'),
            array_intersect_key($info ?? [], ['domain' => 1, 'registrar' => 1, 'createdDate' => 1, 'expiryDate' => 1, 'daysUntilExpiry' => 1])
        );
    }

    /** Solo si el servidor muestra su versión: si la oculta no hay nada que afirmar. */
    private function checkPhpVersion(): ?array {
        if (!preg_match('#PHP/(\d+\.\d+(?:\.\d+)?)(\S*)#i', ($this->headers['x-powered-by'] ?? '') . ' ' . ($this->headers['server'] ?? ''), $m)) return null;
        $support = PhpSupport::status($m[1]);
        // Ubuntu, Debian y otros siguen corrigiendo versiones que PHP ya abandonó.
        $patched = (bool) preg_match('/ubuntu|deb|\.el\d|\.remi/i', $m[2]);
        $state = match (true) {
            $support['state'] !== 'ended' => 'ok',
            $patched => 'distro',
            default => 'ended',
        };
        $vars = ['version' => $m[1], 'branch' => $support['branch'], 'date' => $support['date'] ?? '—'];
        $old = version_compare($support['branch'], '8.0', '<');
        $score = ['ok' => 100, 'distro' => null, 'ended' => $old ? 40 : 60][$state];
        return Scoring::createMetric(
            'php_eol',
            Translator::t('infrastructure.php.name'),
            $m[1],
            "PHP {$m[1]}",
            $score,
            Translator::t("infrastructure.php.desc.$state", $vars),
            $state === 'ok' ? '' : Translator::t('infrastructure.php.recommend'),
            Translator::t('infrastructure.php.solution'),
            ['version' => $m[1], 'endOfLife' => $support['date']]
        );
    }

    private function checkProtocol(): array {
        $state = match (true) {
            $this->httpVersion === '' => 'unknown',
            (float) $this->httpVersion >= 2 => 'modern',
            default => 'old',
        };
        $vars = ['version' => $this->httpVersion];
        return Scoring::createMetric(
            'http_protocol',
            Translator::t('infrastructure.proto.name'),
            $this->httpVersion !== '' ? $this->httpVersion : null,
            $state === 'unknown' ? Translator::t('scan.unverifiable') : "HTTP/{$this->httpVersion}",
            ['modern' => 100, 'old' => 65, 'unknown' => null][$state],
            Translator::t("infrastructure.proto.desc.$state", $vars),
            $state === 'old' ? Translator::t('infrastructure.proto.recommend') : '',
            Translator::t('infrastructure.proto.solution')
        );
    }

    /** Un sitio con público en una sola ciudad no necesita CDN: es una sugerencia. */
    private function checkCdn(): array {
        $cdn = SiteHosting::cdn($this->headers);
        $state = $cdn !== null ? 'ok' : 'none';
        return Scoring::createMetric(
            'cdn',
            Translator::t('infrastructure.cdn.name'),
            $cdn !== null,
            $cdn ?? Translator::t('infrastructure.cdn.display.none'),
            null,
            Translator::t("infrastructure.cdn.desc.$state", ['name' => $cdn ?? '']),
            $cdn !== null ? '' : Translator::t('infrastructure.cdn.recommend'),
            Translator::t('infrastructure.cdn.solution')
        );
    }

    private function checkServer(): array {
        $header = trim($this->headers['server'] ?? '');
        $name = null;
        foreach (['openresty' => 'OpenResty (nginx)', 'nginx' => 'nginx', 'apache' => 'Apache', 'openlitespeed' => 'OpenLiteSpeed', 'litespeed' => 'LiteSpeed', 'cloudflare' => 'Cloudflare', 'microsoft-iis' => 'Microsoft IIS', 'caddy' => 'Caddy'] as $pattern => $label) {
            if (stripos($header, $pattern) !== false) { $name = $label; break; }
        }
        $name ??= $header !== '' ? mb_substr($header, 0, 40) : null;
        return Scoring::createMetric(
            'server',
            Translator::t('infrastructure.server.name'),
            $name,
            $name ?? Translator::t('infrastructure.server.display.none'),
            null,
            Translator::t($name !== null ? 'infrastructure.server.desc.ok' : 'infrastructure.server.desc.none', ['name' => $name ?? '']),
            '',
            Translator::t('infrastructure.server.solution')
        );
    }

    private function checkHosting(): ?array {
        $info = SiteHosting::lookup($this->host);
        if ($info === null) return null;
        $place = implode(', ', array_filter([$info['city'], $info['country']]));
        $vars = ['ip' => $info['ip'], 'provider' => $info['provider'] ?? Translator::t('infrastructure.host.provider.unknown'), 'place' => $place !== '' ? " ($place)" : ''];
        // Detrás de un CDN la IP es del CDN: no dice dónde está el hosting.
        $state = SiteHosting::cdn($this->headers) !== null ? 'hidden' : 'ok';
        return Scoring::createMetric(
            'hosting',
            Translator::t('infrastructure.host.name'),
            $info['ip'],
            Translator::t('infrastructure.host.display', $vars),
            null,
            Translator::t("infrastructure.host.desc.$state", $vars),
            '',
            Translator::t('infrastructure.host.solution')
        );
    }
}
