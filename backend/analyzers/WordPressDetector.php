<?php
/**
 * Detecta WordPress y evalúa su mantenimiento: versión, tema, plugins y lo que
 * la instalación deja expuesto (ver WpExposureChecker).
 */

class WordPressDetector {
    private SiteUrls $urls;
    private HtmlParser $parser;
    private bool $isWordPress = false;

    /** Datos detectados expuestos para otros analyzers */
    private ?string $wpVersion = null;
    private array $plugins = [];
    private array $theme = ['slug' => null, 'name' => null, 'version' => null, 'childTheme' => false, 'parent' => null];

    public function __construct(string $url, string $html, private array $headers) {
        $this->urls = SiteUrls::detect($url, $html, $headers);
        $this->parser = (new HtmlParser())->loadHtml($html);
    }

    public function analyze(): array {
        $this->isWordPress = $this->detectWordPress();
        if (!$this->isWordPress) {
            return ModuleResult::build('wordpress', 'blocks', [Scoring::createMetric(
                'wp_detected',
                Translator::t('wordpress.not_wp.name'),
                false,
                Translator::t('wordpress.not_wp.display'),
                null,
                Translator::t('wordpress.not_wp.description'),
                '',
                Translator::t('wordpress.not_wp.solution')
            )], Translator::t('wordpress.not_wp.module_summary'));
        }

        $this->wpVersion = $this->detectVersion();
        $this->theme = WpExtensions::theme($this->urls);
        $this->plugins = WpExtensions::plugins($this->urls, $this->wpVersion);
        $exposure = new WpExposureChecker($this->urls);

        return ModuleResult::build('wordpress', 'blocks', [
            $this->versionMetric(),
            $this->themeMetric(),
            $this->pluginsMetric(),
            $this->abandonedMetric(),
            $exposure->checkUsers(),
            $exposure->checkXmlRpc(),
            $exposure->checkPhpErrors(),
            $exposure->checkSensitiveFiles(),
        ]);
    }

    /** Direcciones que ayudan a reconocer WordPress y su versión. */
    public static function requests(SiteUrls $urls): array {
        return [$urls->rest(), "{$urls->wpSite}/wp-login.php", "{$urls->wpHome}/feed/"];
    }

    private function detectWordPress(): bool {
        if (stripos((string) $this->parser->getMeta('generator'), 'wordpress') !== false) return true;
        if ($this->urls->hasWordPressMarkup || $this->generatorVersion() !== null) return true;

        // Sitios que ocultan sus rutas: WordPress se reconoce por el contenido
        // de estas respuestas, no por su código. Un 200 lo da cualquier SPA.
        $api = Fetcher::get($this->urls->rest(), 5, true, 0);
        $data = $api['statusCode'] === 200 ? json_decode($api['body'], true) : null;
        if (is_array($data) && in_array('wp/v2', (array) ($data['namespaces'] ?? []), true)) return true;

        $login = Fetcher::get("{$this->urls->wpSite}/wp-login.php", 5, true, 0);
        return $login['statusCode'] === 200 && preg_match('/id=["\']loginform["\']|name=["\']wp-submit["\']/', $login['body']) === 1;
    }

    private function generatorVersion(): ?string {
        return preg_match('/<meta[^>]+content=["\']WordPress (\d+\.\d+(?:\.\d+)?)/i', $this->urls->html, $m) ? $m[1] : null;
    }

    private function detectVersion(): ?string {
        $version = $this->generatorVersion();
        if ($version !== null) return $version;

        $feed = Fetcher::get("{$this->urls->wpHome}/feed/", 6, true, 0);
        if ($feed['statusCode'] === 200 && preg_match('#<generator>\s*https?://(?:www\.)?wordpress\.org/\?v=(\d+\.\d+(?:\.\d+)?)\s*</generator>#i', $feed['body'], $m)) {
            return $m[1];
        }

        // Los archivos del núcleo llevan "?ver=<versión de WordPress>". Solo
        // estos: el resto usa la versión de su propia librería.
        $core = '#/wp-includes/(?:css/dist/block-library/(?:style|common)(?:\.min)?\.css|js/wp-embed(?:\.min)?\.js|js/wp-emoji-release(?:\.min)?\.js|css/dashicons(?:\.min)?\.css)\?(?:[^"\'\s]*&(?:amp;|\#038;)?)?ver=(\d+\.\d+(?:\.\d+)?)(?=["\'&\s\\\\])#i';
        return preg_match($core, $this->urls->html, $m) ? $m[1] : null;
    }

    private function versionMetric(): array {
        $version = $this->wpVersion;
        $latest = WpCoreVersion::latest();
        $vars = ['version' => $version ?? '', 'latest' => $latest ?? ''];

        if ($version === null || $latest === null) {
            $state = $version === null ? 'unknown' : 'no_reference';
            $score = null;
        } elseif (version_compare($version, $latest, '>=')) {
            [$state, $score] = ['current', 100];
        } else {
            // Una rama anterior que recibe parches de seguridad no es lo mismo
            // que una instalación sin parches.
            $patch = WpCoreVersion::latestInBranch($version);
            $patched = $patch !== null && version_compare($version, $patch, '>=');
            [$latestMajor, $major] = [(float) WpCoreVersion::branch($latest), (float) WpCoreVersion::branch($version)];
            $behind = (int) round(($latestMajor - $major) * 10);
            $vars['patch'] = $patch ?? $latest;
            if ($patched) {
                [$state, $score] = ['old_branch', $behind <= 1 ? 80 : ($behind <= 3 ? 72 : 60)];
            } else {
                [$state, $score] = ['outdated', $behind <= 0 ? 70 : ($behind <= 3 ? 60 : 50)];
            }
        }

        return Scoring::createMetric(
            'wp_version',
            Translator::t('wordpress.version.name'),
            $version,
            $version !== null ? "WordPress $version" : Translator::t('scan.unverifiable'),
            $score,
            Translator::t("wordpress.version.desc.$state", $vars),
            $score !== null && $score < 100 ? Translator::t('wordpress.version.recommendation', $vars) : '',
            Translator::t('wordpress.version.solution'),
            ['latestVersion' => $latest]
        );
    }

    private function themeMetric(): array {
        $theme = $this->theme;
        $details = ['themeName' => $theme['name'], 'themeVersion' => $theme['version'], 'childTheme' => $theme['childTheme']];
        if ($theme['slug'] === null) {
            return $this->metric('wp_theme', 'theme', null, null, 'missing', [], $details);
        }

        // El que se actualiza desde fuera es el tema padre; el hijo es propio del sitio.
        $base = $theme['parent'] ?? $theme;
        $info = RemoteJson::one(WpExtensions::themeInfoSpec($base['slug']))['data'] ?? [];
        $latest = isset($info['version']) ? (string) $info['version'] : null;
        $vars = [
            'display' => $theme['name'] . ($theme['version'] !== null ? " v{$theme['version']}" : ''),
            'parent' => $base['name'],
            'version' => $base['version'] ?? '',
            'latest' => $latest ?? '',
        ];
        [$score, $state] = match (true) {
            $base['version'] === null || $latest === null => [null, $theme['childTheme'] ? 'child' : 'found'],
            version_compare($base['version'], $latest, '<') => [75, 'outdated'],
            default => [100, 'current'],
        };
        return $this->metric('wp_theme', 'theme', $theme['name'], $score, $state, $vars, $details);
    }

    private function pluginsMetric(): array {
        $count = count($this->plugins);
        $details = ['plugins' => $this->plugins];
        if ($count === 0) return $this->metric('wp_plugins', 'plugins', 0, null, 'none', [], $details);

        $comparable = array_filter($this->plugins, fn($p) => $p['detectedVersion'] !== null && $p['latestVersion'] !== null);
        $outdated = array_values(array_filter($comparable, fn($p) => $p['outdated']));
        $vars = [
            'count' => $count,
            'checked' => count($comparable),
            'outdated' => count($outdated),
            'unverified' => $count - count($comparable),
            'list' => implode(', ', array_map(fn($p) => "{$p['name']} {$p['detectedVersion']} → {$p['latestVersion']}", array_slice($outdated, 0, 5))),
        ];
        // "Al día" solo se puede decir de los plugins cuya versión se conoce.
        if (!$comparable) return $this->metric('wp_plugins', 'plugins', $count, null, 'unverified', $vars, $details);

        $penalty = 0;
        foreach ($outdated as $p) {
            $penalty += (int) $p['detectedVersion'] < (int) $p['latestVersion'] ? 15 : 8;
        }
        $state = $outdated ? 'outdated' : ($vars['unverified'] > 0 ? 'partial' : 'current');
        return $this->metric('wp_plugins', 'plugins', $count, max(50, 100 - $penalty), $state, $vars, $details);
    }

    /** Plugins retirados de wordpress.org o sin mantenimiento: ya no reciben parches. */
    private function abandonedMetric(): ?array {
        $known = array_filter($this->plugins, fn($p) => in_array($p['directory'], ['listed', 'closed'], true));
        if (!$known) return null;

        $closed = array_values(array_filter($known, fn($p) => $p['directory'] === 'closed'));
        $limit = date('Y-m-d', strtotime('-2 years'));
        $stale = array_values(array_filter($known, fn($p) => ($p['lastUpdated'] ?? '') !== '' && $p['lastUpdated'] !== null && $p['lastUpdated'] < $limit));
        $unsafe = array_filter($closed, fn($p) => str_contains((string) $p['closedReason'], 'security'));

        $describe = function (array $p) use ($unsafe): string {
            if ($p['directory'] === 'listed') return Translator::t('wordpress.abandoned.item.stale', ['name' => $p['name'], 'date' => $p['lastUpdated']]);
            return Translator::t(in_array($p, $unsafe, true) ? 'wordpress.abandoned.item.security' : 'wordpress.abandoned.item.closed', ['name' => $p['name'], 'date' => $p['closedDate'] ?? '—']);
        };
        // Cerrado sin motivo de seguridad puede ser un plugin de pago que se
        // mudó a su propia tienda (WPML): se avisa, pero no se da por abandonado.
        $affected = [...$unsafe, ...$stale];
        [$state, $score] = match (true) {
            $unsafe !== [] => ['found', 35],
            $stale !== [] => ['found', 72],
            $closed !== [] => ['moved', null],
            default => ['none', 100],
        };
        if ($state === 'moved') $affected = $closed;
        return $this->metric(
            'plugins_abandoned', 'abandoned', count($affected), $score, $state,
            ['count' => count($affected), 'list' => implode('; ', array_map($describe, $affected)), 'checked' => count($known)],
            ['plugins' => array_map(fn($p) => array_intersect_key($p, array_flip(['slug', 'name', 'directory', 'closedDate', 'closedReason', 'lastUpdated'])), $affected)]
        );
    }

    private function metric(string $id, string $key, mixed $value, ?int $score, string $state, array $vars = [], array $details = []): array {
        return Scoring::createMetric(
            $id,
            Translator::t("wordpress.$key.name"),
            $value,
            Translator::t("wordpress.$key.display.$state", $vars),
            $score,
            Translator::t("wordpress.$key.desc.$state", $vars),
            $score !== null && $score < 100 || $state === 'moved' ? Translator::t($state === 'moved' ? "wordpress.$key.recommendation.moved" : "wordpress.$key.recommendation", $vars) : '',
            Translator::t("wordpress.$key.solution"),
            $details
        );
    }

    public function isWordPress(): bool {
        return $this->isWordPress;
    }

    public function getDetectedWpVersion(): ?string {
        return $this->wpVersion;
    }

    /** Lista de WpExtensions::plugins(). */
    public function getDetectedPlugins(): array {
        return $this->plugins;
    }

    /** ['slug','name','version','childTheme','parent' => ?['slug','name','version']] */
    public function getDetectedThemeInfo(): array {
        return $this->theme;
    }
}
