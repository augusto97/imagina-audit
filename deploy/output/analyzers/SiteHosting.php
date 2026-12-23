<?php
/**
 * Dónde está alojado el sitio: IP, proveedor, ubicación y CDN.
 */

class SiteHosting {
    /** header (o "header: texto") → CDN que lo envía. */
    private const CDN_HEADERS = [
        'cf-ray' => 'Cloudflare', 'x-vercel-id' => 'Vercel', 'x-nf-request-id' => 'Netlify',
        'x-amz-cf-id' => 'Amazon CloudFront', 'x-sucuri-id' => 'Sucuri', 'x-iinfo' => 'Imperva',
        'x-hcdn-request-id' => 'Hostinger CDN', 'cdn-pullzone' => 'Bunny CDN', 'x-qc-pop' => 'QUIC.cloud',
        'x-akamai-transformed' => 'Akamai', 'akamai-grn' => 'Akamai', 'x-azure-ref' => 'Azure Front Door',
        'x-fastly-request-id' => 'Fastly', 'x-kinsta-cache' => 'Kinsta CDN', 'x-77-cache' => 'CDN77',
        'x-edge-location' => 'KeyCDN', 'x-sg-cdn' => 'SiteGround CDN', 'x-github-request-id' => 'GitHub Pages',
        'server: cloudflare' => 'Cloudflare', 'server: hcdn' => 'Hostinger CDN', 'server: vercel' => 'Vercel',
        'server: netlify' => 'Netlify', 'server: bunnycdn' => 'Bunny CDN', 'server: keycdn' => 'KeyCDN',
        'server: akamai' => 'Akamai', 'server: ecs' => 'Edgecast', 'server: gocache' => 'GoCache', 'server: azion' => 'Azion',
        'via: cloudfront' => 'Amazon CloudFront', 'via: 1.1 google' => 'Google Cloud CDN',
        'x-served-by: cache-' => 'Fastly', 'x-cdn: imperva' => 'Imperva', 'x-cdn: incapsula' => 'Imperva',
        'x-cache: cloudfront' => 'Amazon CloudFront', 'x-proxy-cache-info: dt:' => 'SiteGround CDN',
    ];

    /** Texto en el DNS inverso o en el dueño de la IP → proveedor conocido. */
    private const PROVIDERS = [
        'cloudflare' => 'Cloudflare', 'amazonaws' => 'Amazon AWS', 'amazon' => 'Amazon AWS', 'cloudfront' => 'Amazon AWS',
        'googleusercontent' => 'Google Cloud', 'google' => 'Google Cloud', 'digitalocean' => 'DigitalOcean',
        'linode' => 'Linode (Akamai)', 'akamai' => 'Akamai', 'fastly' => 'Fastly', 'vultr' => 'Vultr', 'choopa' => 'Vultr',
        'ovh' => 'OVH', 'hetzner' => 'Hetzner', 'your-server.de' => 'Hetzner', 'siteground' => 'SiteGround', 'sgvps' => 'SiteGround',
        'secureserver' => 'GoDaddy', 'godaddy' => 'GoDaddy', 'hostgator' => 'HostGator', 'bluehost' => 'Bluehost',
        'unifiedlayer' => 'Bluehost / HostGator', 'web-hosting.com' => 'Namecheap', 'namecheap' => 'Namecheap',
        'dreamhost' => 'DreamHost', 'wpengine' => 'WP Engine', 'kinsta' => 'Kinsta', 'pantheon' => 'Pantheon',
        'rackspace' => 'Rackspace', 'microsoft' => 'Microsoft Azure', 'azure' => 'Microsoft Azure', 'contabo' => 'Contabo',
        'hostinger' => 'Hostinger', 'hstgr' => 'Hostinger', 'ionos' => 'IONOS', '1&1' => 'IONOS', 'automattic' => 'Automattic (WordPress.com)',
        'liquidweb' => 'Liquid Web', 'liquid web' => 'Liquid Web', 'inmotion' => 'InMotion Hosting', 'a2hosting' => 'A2 Hosting',
        'hostpapa' => 'HostPapa', 'colombiahosting' => 'Colombia Hosting', 'banahosting' => 'Banahosting', 'vercel' => 'Vercel',
    ];

    public static function cdn(array $headers): ?string {
        foreach (self::CDN_HEADERS as $rule => $name) {
            [$header, $text] = array_pad(explode(': ', $rule, 2), 2, null);
            if (isset($headers[$header]) && ($text === null || stripos($headers[$header], $text) !== false)) return $name;
        }
        return null;
    }

    /** Consulta de la IP que se precarga, o null si el host no resuelve. */
    public static function spec(string $host): ?array {
        $ip = Fetcher::hostIp($host);
        return $ip === null ? null : [
            // El plan gratuito de este servicio solo responde por HTTP. Solo viaja la IP pública.
            'url' => "http://ip-api.com/json/$ip?fields=status,country,city,isp,org,reverse",
            'cache' => "ipinfo_$ip",
            'ttl' => 604800,
        ];
    }

    /** @return array|null ip, provider, country, city, reverseDns, nameservers */
    public static function lookup(string $host): ?array {
        $ip = Fetcher::hostIp($host);
        if ($ip === null) return null;
        $data = RemoteJson::one(self::spec($host))['data'] ?? [];
        if (($data['status'] ?? '') !== 'success') $data = [];

        $owner = trim((string) ($data['org'] ?? '')) ?: trim((string) ($data['isp'] ?? ''));
        $provider = null;
        $text = strtolower(($data['reverse'] ?? '') . ' ' . ($data['isp'] ?? '') . ' ' . $owner);
        foreach (self::PROVIDERS as $pattern => $name) {
            if (str_contains($text, $pattern)) { $provider = $name; break; }
        }
        $domain = DomainName::registrable($host);
        return [
            'ip' => $ip,
            'provider' => $provider ?? ($owner !== '' ? $owner : null),
            'country' => ($data['country'] ?? '') ?: null,
            'city' => ($data['city'] ?? '') ?: null,
            'reverseDns' => ($data['reverse'] ?? '') ?: null,
            'nameservers' => $domain === null ? [] : array_map(fn($ns) => rtrim($ns, '.'), DnsLookup::records($domain, 'NS') ?? []),
        ];
    }
}
