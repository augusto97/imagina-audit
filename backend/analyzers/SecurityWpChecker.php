<?php
/**
 * Carpetas y archivos de WordPress que no deberían estar a la vista, y
 * plugin de seguridad. Aplica solo si el sitio es WordPress.
 */

class SecurityWpChecker {
    /** Plugins y servicios de seguridad: slug → nombre. */
    private const SECURITY_PLUGINS = [
        'wordfence' => 'Wordfence',
        'better-wp-security' => 'Solid Security',
        'all-in-one-wp-security-and-firewall' => 'All-In-One Security',
        'sucuri-scanner' => 'Sucuri Security',
        'wp-simple-firewall' => 'Shield Security',
        'really-simple-ssl' => 'Really Simple Security',
        'defender-security' => 'Defender',
        'malcare-security' => 'MalCare',
        'ninjafirewall' => 'NinjaFirewall',
        'cleantalk-spam-protect' => 'CleanTalk',
        'jetpack-protect' => 'Jetpack Protect',
    ];
    /** Los que no cargan nada en la portada: solo se ven por su readme. */
    private const PROBED = ['wordfence', 'better-wp-security', 'all-in-one-wp-security-and-firewall', 'sucuri-scanner'];

    public function __construct(private SiteUrls $urls, private array $headers, private array $plugins = []) {}

    /** Direcciones que se piden junto al resto de la página. */
    public static function requests(SiteUrls $urls): array {
        return [
            "{$urls->wpSite}/wp-content/uploads/",
            "{$urls->wpSite}/wp-content/plugins/",
            "{$urls->wpSite}/readme.html",
            ...array_map(fn($slug) => "{$urls->wpSite}/wp-content/plugins/$slug/readme.txt", self::PROBED),
        ];
    }

    /** Instaladores: se piden al final porque algunos firewalls bloquean al verlos. */
    public static function installerUrls(SiteUrls $urls): array {
        return [
            '/wp-admin/install.php' => "{$urls->wpSite}/wp-admin/install.php",
            '/wp-admin/setup-config.php' => "{$urls->wpSite}/wp-admin/setup-config.php?step=1",
            '/installer.php' => "{$urls->origin}/installer.php",
        ];
    }

    public static function fetchInstallers(SiteUrls $urls): array {
        return Fetcher::multiGet(self::installerUrls($urls), 5, false, 65536);
    }

    /**
     * install.php siempre existe y en un sitio ya instalado solo dice "ya está
     * instalado". El peligro es que muestre el formulario: cualquiera podría
     * quedarse con el sitio.
     */
    public function checkInstallFiles(): array {
        $signatures = [
            '/wp-admin/install.php' => '/<(?:form|input)[^>]+(?:id=["\']setup["\']|name=["\']weblog_title["\'])/i',
            '/wp-admin/setup-config.php' => '/<input[^>]+name=["\']dbname["\']/i',
            '/installer.php' => '/duplicator/i',
        ];
        $open = [];
        $answered = 0;
        foreach (self::fetchInstallers($this->urls) as $path => $response) {
            if ($response['statusCode'] > 0) $answered++;
            if ($response['statusCode'] === 200 && preg_match($signatures[$path], $response['body'])) $open[] = $path;
        }
        $state = $open ? 'open' : ($answered ? 'ok' : 'unknown');
        return $this->metric('wp_install_files', 'install', count($open), ['open' => 0, 'ok' => 100, 'unknown' => null][$state], $state, ['list' => implode(', ', $open)], ['files' => $open]);
    }

    public function checkDirectoryListing(): array {
        $listings = [];
        $answered = 0;
        foreach (['/wp-content/uploads/', '/wp-content/plugins/'] as $dir) {
            $response = Fetcher::get($this->urls->wpSite . $dir, 5, true, 0);
            if ($response['statusCode'] > 0) $answered++;
            if ($response['statusCode'] === 200 && preg_match('#<title>\s*(?:Index of|Directory listing for|Índice de)\s+/#iu', $response['body'])) $listings[] = $dir;
        }
        $state = $listings ? 'exposed' : ($answered ? 'ok' : 'unknown');
        return $this->metric(
            'directory_listing', 'dir', count($listings), ['exposed' => 65, 'ok' => 100, 'unknown' => null][$state], $state,
            ['count' => count($listings), 'list' => implode(', ', $listings)], ['exposed' => $listings]
        );
    }

    /** readme.html viene con WordPress y no es un riesgo: se sugiere borrarlo, no resta. */
    public function checkInfoFiles(): ?array {
        $response = Fetcher::get("{$this->urls->wpSite}/readme.html", 5, false, 0);
        if ($response['statusCode'] !== 200 || !preg_match('#<title>\s*WordPress#i', $response['body'])) return null;
        return Scoring::createMetric(
            'wp_info_files',
            Translator::t('security.wpinfo.name'),
            1,
            Translator::t('security.wpinfo.display'),
            null,
            Translator::t('security.wpinfo.desc'),
            Translator::t('security.wpinfo.recommend'),
            Translator::t('security.wpinfo.solution'),
            ['files' => ['/readme.html']]
        );
    }

    /**
     * Informativo: desde fuera se puede ver que hay protección, pero no
     * afirmar que falta (un 403 tampoco prueba que el plugin esté instalado).
     */
    public function checkSecurityPlugin(): array {
        $found = [];
        foreach (array_column($this->plugins, 'slug') as $slug) {
            if (isset(self::SECURITY_PLUGINS[$slug])) $found[self::SECURITY_PLUGINS[$slug]] = true;
        }
        foreach (self::PROBED as $slug) {
            $readme = Fetcher::get("{$this->urls->wpSite}/wp-content/plugins/$slug/readme.txt", 5, false, 0);
            if ($readme['statusCode'] === 200 && preg_match('/^\s*===\s.+===/', $readme['body'])) $found[self::SECURITY_PLUGINS[$slug]] = true;
        }
        $edge = ['cf-ray' => 'Cloudflare', 'x-sucuri-id' => 'Sucuri Firewall', 'x-iinfo' => 'Imperva', 'x-akamai-transformed' => 'Akamai'];
        foreach ($edge as $header => $name) {
            if (isset($this->headers[$header])) $found[$name] = true;
        }
        $names = array_keys($found);
        return Scoring::createMetric(
            'security_plugin',
            Translator::t('security.splugin.name'),
            count($names),
            $names ? implode(', ', $names) : Translator::t('security.splugin.display.none'),
            null,
            Translator::t($names ? 'security.splugin.desc.ok' : 'security.splugin.desc.none', ['name' => implode(', ', $names)]),
            $names ? '' : Translator::t('security.splugin.recommend'),
            Translator::t('security.splugin.solution'),
            ['detected' => $names]
        );
    }

    private function metric(string $id, string $key, mixed $value, ?int $score, string $state, array $vars, array $details): array {
        return Scoring::createMetric(
            $id,
            Translator::t("security.$key.name"),
            $value,
            Translator::t("security.$key.display.$state", $vars),
            $score,
            Translator::t("security.$key.desc.$state", $vars),
            $score !== null && $score < 100 ? Translator::t("security.$key.recommend") : '',
            Translator::t("security.$key.solution"),
            $details
        );
    }
}
