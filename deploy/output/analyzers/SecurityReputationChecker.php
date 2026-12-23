<?php
/**
 * Reputación del dominio: protección del correo (SPF y DMARC) y listas negras
 * de Google Safe Browsing.
 */

class SecurityReputationChecker {
    public function __construct(private string $url, private string $host) {}

    /** Consultas DNS que se precargan con el resto de servicios. */
    public static function dnsSpecs(string $host): array {
        $domain = self::mailDomain($host);
        if ($domain === null) return [];
        return [DnsLookup::spec($domain, 'MX'), DnsLookup::spec($domain, 'TXT'), DnsLookup::spec("_dmarc.$domain", 'TXT'), DnsLookup::spec($domain, 'DS')];
    }

    /** Dominio cuyo correo es del cliente; null en subdominios prestados. */
    private static function mailDomain(string $host): ?string {
        return DomainName::isHostedSubdomain($host) ? null : DomainName::registrable($host);
    }

    public function checkSpf(): ?array {
        $domain = self::mailDomain($this->host);
        if ($domain === null) return null;
        $state = $this->mailState($domain);
        $value = '';
        if ($state === null) {
            $records = self::matching(DnsLookup::records($domain, 'TXT'), '/^v=spf1(?:\s|$)/i');
            $value = $records[0] ?? '';
            $state = match (true) {
                $records === null => 'unknown',
                $records === [] => 'missing',
                count($records) > 1 => 'multiple',
                (bool) preg_match('/\s\+?all\b/i', $value) => 'open',
                (bool) preg_match('/\s[~-]all\b|\sredirect=/i', $value) => 'ok',
                default => 'neutral',
            };
        }
        return $this->mailMetric('spf', $state, ['ok' => 100, 'neutral' => 75, 'missing' => 55, 'multiple' => 55, 'open' => 45], $domain, $value);
    }

    public function checkDmarc(): ?array {
        $domain = self::mailDomain($this->host);
        if ($domain === null) return null;
        $state = $this->mailState($domain);
        $value = '';
        if ($state === null) {
            $records = self::matching(DnsLookup::records("_dmarc.$domain", 'TXT'), '/^v\s*=\s*DMARC1\b/i');
            $value = $records[0] ?? '';
            $state = match (true) {
                $records === null => 'unknown',
                $records === [] => 'missing',
                // La norma manda ignorar DMARC cuando hay más de un registro.
                count($records) > 1 => 'multiple',
                (bool) preg_match('/;\s*p\s*=\s*(?:quarantine|reject)\b/i', $value) => 'ok',
                default => 'monitor',
            };
        }
        return $this->mailMetric('dmarc', $state, ['ok' => 100, 'monitor' => 75, 'missing' => 55, 'multiple' => 55], $domain, $value);
    }

    /** 'unknown' si no se pudo consultar, 'no_mail' si no recibe correo, null si hay que seguir. */
    private function mailState(string $domain): ?string {
        $mx = DnsLookup::records($domain, 'MX');
        if ($mx === null) return 'unknown';
        // "0 ." es la forma oficial de decir "este dominio no usa correo".
        return array_filter($mx, fn($r) => !preg_match('/^\d+\s+\.?$/', trim($r))) ? null : 'no_mail';
    }

    private static function matching(?array $records, string $pattern): ?array {
        return $records === null ? null : array_values(array_filter($records, fn($r) => preg_match($pattern, trim($r))));
    }

    private function mailMetric(string $id, string $state, array $scores, string $domain, string $value): array {
        $score = $scores[$state] ?? null;
        return Scoring::createMetric(
            $id,
            Translator::t("security.$id.name"),
            $state === 'unknown' ? null : $state === 'ok',
            Translator::t("security.$id.display.$state"),
            $score,
            Translator::t("security.$id.desc.$state", ['domain' => $domain]),
            $score !== null && $score < 100 ? Translator::t("security.$id.recommend.$state") : '',
            Translator::t("security.$id.solution"),
            ['value' => $value, 'domain' => $domain]
        );
    }

    /** Usa la misma clave de Google que PageSpeed. */
    public function checkSafeBrowsing(): array {
        $threats = null;
        $apiKey = PageSpeed::resolveApiKey();
        if ($apiKey !== '') {
            $response = Fetcher::post('https://safebrowsing.googleapis.com/v4/threatMatches:find?key=' . urlencode($apiKey), [
                'client' => ['clientId' => 'imagina-audit', 'clientVersion' => '1.0'],
                'threatInfo' => [
                    'threatTypes' => ['MALWARE', 'SOCIAL_ENGINEERING', 'UNWANTED_SOFTWARE', 'POTENTIALLY_HARMFUL_APPLICATION'],
                    'platformTypes' => ['ANY_PLATFORM'],
                    'threatEntryTypes' => ['URL'],
                    'threatEntries' => [['url' => $this->url]],
                ],
            ], 5);
            $data = $response['statusCode'] === 200 ? json_decode($response['body'], true) : null;
            if (is_array($data)) {
                $threats = array_values(array_unique(array_map(fn($t) => (string) ($t['threatType'] ?? '?'), $data['matches'] ?? [])));
            }
        }
        $state = $threats === null ? 'na' : ($threats ? 'bad' : 'ok');
        $vars = ['types' => implode(', ', $threats ?? [])];
        return Scoring::createMetric(
            'safe_browsing',
            Translator::t('security.sb.name'),
            $threats === null ? null : !$threats,
            Translator::t("security.sb.display.$state"),
            ['na' => null, 'bad' => 0, 'ok' => 100][$state],
            Translator::t("security.sb.desc.$state", $vars),
            $threats ? Translator::t('security.sb.recommend') : '',
            Translator::t('security.sb.solution'),
            ['threatTypes' => $threats ?? []]
        );
    }
}
