<?php
/**
 * Checks del snapshot sobre el servidor y la configuración de WordPress:
 * versiones, límites, depuración, caches y ajustes de seguridad.
 *
 * Una opción de gusto o un valor de fábrica inofensivo (prefijo wp_, GD en vez
 * de Imagick, editor de archivos) se informa sin nota: no es un problema.
 */

class WpSnapshotEnvironmentChecker extends WpSnapshotChecker {
    /** Sin estas extensiones WordPress o sus plugins pierden funciones. */
    private const NEEDED_EXTENSIONS = ['curl', 'mbstring', 'openssl', 'xml', 'zip', 'fileinfo'];

    /** Última rama antigua → [nota, clave] de cada motor de base de datos. */
    private const DATABASE_AGE = [
        'mysql' => [['5.7', 55, 'very_old'], ['8.0', 72, 'old']],
        'mariadb' => [['10.3', 55, 'very_old'], ['10.6', 75, 'old']],
    ];

    public function analyzeWpVersion(): ?array {
        $version = (string) ($this->section('environment')['wp_version'] ?? '');
        if ($version === '') return null;
        ['state' => $state, 'score' => $score, 'latest' => $latest, 'patch' => $patch] = WpCoreVersion::assess($version);
        $vars = ['version' => $version, 'latest' => $latest ?? '', 'patch' => $patch ?? $latest ?? ''];
        return $this->metric('wp_version_internal', 'wpver', $version, $state, $score, $vars, ['current' => $version, 'latest' => $latest]);
    }

    public function analyzePhp(): array {
        $env = $this->section('environment');
        $version = (string) ($env['php_version'] ?? '');
        $memory = (string) ($env['php_memory_limit'] ?? '');
        $wpMemory = (string) ($env['wp_memory_limit'] ?? '');
        $seconds = (int) ($env['php_max_execution'] ?? 0);
        $extensions = (array) ($env['php_extensions'] ?? []);
        $details = ['phpVersion' => $version, 'memoryLimit' => $memory, 'wpMemoryLimit' => $wpMemory, 'maxExecution' => $seconds, 'extensions' => $extensions, 'missingExtensions' => []];
        if ($version === '') return $this->metric('env_php', 'php', '', 'unknown', null, [], $details);

        $issues = [];
        $scores = [100];
        $add = function (string $issue, int $score, array $vars = []) use (&$issues, &$scores): void {
            $issues[] = self::text("php.issue.$issue", $vars);
            $scores[] = $score;
        };

        $support = PhpSupport::status($version);
        // Ubuntu, Debian y otros siguen corrigiendo versiones que PHP ya abandonó.
        if ($support['state'] === 'ended' && !preg_match('/ubuntu|deb|\.el\d|\.remi/i', $version)) {
            $add('eol', version_compare($support['branch'], '8.0', '<') ? 40 : 60, ['version' => $version, 'date' => $support['date'] ?? '—']);
        }

        // WordPress solo sube la memoria de PHP, nunca la baja: vale la mayor.
        $limits = array_filter([self::iniMegabytes($memory), self::iniMegabytes($wpMemory)], fn($mb) => $mb !== null);
        $available = $limits ? max($limits) : null;
        if ($available !== null && $available < 128) $add('low_memory', $available < 64 ? 55 : 75, ['value' => round($available) . 'M']);
        if ($seconds > 0 && $seconds < 30) $add('low_exec', 75, ['value' => $seconds]);

        $missing = array_values(array_filter(self::NEEDED_EXTENSIONS, fn($name) => ($extensions[$name] ?? true) === false));
        // Con GD o con Imagick alcanza para procesar imágenes.
        if (($extensions['gd'] ?? true) === false && ($extensions['imagick'] ?? true) === false) $missing[] = 'gd';
        if ($missing) $add('missing_ext', 65, ['list' => implode(', ', $missing)]);

        $vars = ['version' => $version, 'memory' => $memory ?: '—', 'exec' => $seconds, 'issues' => implode('; ', $issues)];
        return $this->metric('env_php', 'php', $version, $issues ? 'bad' : 'ok', min($scores), $vars, ['missingExtensions' => $missing] + $details);
    }

    public function analyzeDatabase(): ?array {
        $env = $this->section('environment');
        $raw = (string) ($env['db_version'] ?? '');
        if ($raw === '') return null;
        $type = (string) ($env['db_type'] ?? '');
        $isMaria = stripos($type . $raw, 'maria') !== false;
        // MariaDB puede anunciarse como "5.5.5-10.11.6-MariaDB": cuenta la segunda.
        if (!preg_match('/(\d+\.\d+(?:\.\d+)?)-maria/i', $raw, $m) && !preg_match('/\d+\.\d+(?:\.\d+)?/', $raw, $m)) return null;
        $version = $m[1] ?? $m[0];

        [$score, $state] = [100, 'ok'];
        foreach (self::DATABASE_AGE[$isMaria ? 'mariadb' : 'mysql'] as [$limit, $limitScore, $limitState]) {
            if (version_compare($version, $limit, '<')) {
                [$score, $state] = [$limitScore, $limitState];
                break;
            }
        }
        $vars = ['type' => $isMaria ? 'MariaDB' : ($type ?: 'MySQL'), 'version' => $version, 'target' => $isMaria ? '10.11' : '8.4'];
        return $this->metric('env_database', 'envdb', $raw, $state, $score, $vars, ['dbType' => $type, 'dbVersion' => $raw, 'isMariaDB' => $isMaria]);
    }

    public function analyzeUploadLimits(): ?array {
        $env = $this->section('environment');
        $upload = (string) ($env['php_max_upload'] ?? '');
        $post = (string) ($env['php_post_max_size'] ?? '');
        // Un archivo tiene que caber en los dos límites. En PHP, 0 es "sin límite".
        $limits = array_filter([self::iniMegabytes($upload), self::iniMegabytes($post)]);
        if (!$limits) return null;
        $mb = min($limits);
        [$state, $score] = $mb >= 32 ? ['ok', 100] : ($mb >= 8 ? ['small', null] : ['bad', 65]);
        return $this->metric('env_upload', 'upload', $upload, $state, $score, ['upload' => $upload ?: '—', 'post' => $post ?: '—'], ['maxUpload' => $upload, 'postMax' => $post]);
    }

    public function analyzeWpDebug(): ?array {
        $env = $this->section('environment');
        $debug = $this->securityCheck('wp_debug')['value'] ?? $env['wp_debug'] ?? null;
        if ($debug === null) return null;
        $debug = (bool) $debug;
        $display = (bool) ($this->securityCheck('wp_debug_display')['value'] ?? $env['wp_debug_display'] ?? false);
        [$state, $score] = !$debug ? ['off', 100] : ($display ? ['visible', 55] : ['log', null]);
        return $this->metric('wp_debug', 'wpdebug', $debug, $state, $score, [], ['debug' => $debug, 'display' => $display, 'log' => $env['wp_debug_log'] ?? false]);
    }

    public function analyzeFileEditing(): ?array {
        $check = $this->securityCheck('file_editing');
        if ($check === null) return null;
        $blocked = (bool) ($check['value'] ?? false);
        return $this->metric('file_editing', 'fileedit', $blocked, $blocked ? 'blocked' : 'enabled', $blocked ? 100 : null, [], ['disallow_file_edit' => $blocked]);
    }

    public function analyzeXmlRpc(): ?array {
        $check = $this->securityCheck('xmlrpc');
        if ($check === null) return null;
        $enabled = (bool) ($check['value'] ?? false);
        return $this->metric('xmlrpc_status', 'xmlrpc', $enabled, $enabled ? 'active' : 'inactive', $enabled ? 75 : 100, [], ['enabled' => $enabled]);
    }

    public function analyzeAutoUpdates(): ?array {
        $check = $this->securityCheck('auto_updates_core');
        if ($check === null) return null;
        $enabled = (bool) ($check['value'] ?? false);
        // Actualizar a mano también es válido: se sugiere, no resta.
        return $this->metric('core_auto_updates', 'autoupd', $enabled, $enabled ? 'enabled' : 'manual', $enabled ? 100 : null, [], ['enabled' => $enabled]);
    }

    /** Cambiar el prefijo wp_ no protege de una inyección SQL: solo se informa. */
    public function analyzeDbPrefix(): ?array {
        $check = $this->securityCheck('db_prefix');
        if ($check === null) return null;
        $custom = (bool) ($check['value'] ?? false);
        return $this->metric('db_prefix_status', 'dbprefix', $custom, $custom ? 'custom' : 'default', null, [], ['isCustom' => $custom]);
    }

    public function analyzeSsl(): ?array {
        $check = $this->securityCheck('ssl');
        $scheme = strtolower((string) parse_url((string) ($this->snapshot['site_url'] ?? ''), PHP_URL_SCHEME));
        if ($check === null && $scheme === '') return null;
        // Detrás de un proxy, PHP puede no ver el HTTPS: manda la dirección del sitio.
        $active = $scheme === 'https' || ($scheme === '' && (bool) ($check['value'] ?? false));
        return $this->metric('ssl_internal', 'sslint', $active, $active ? 'on' : 'off', $active ? 100 : 40, [], ['active' => $active]);
    }

    public function analyzeObjectCache(): ?array {
        $perf = $this->section('performance');
        if (!isset($perf['object_cache_active'])) return null;
        $active = (bool) $perf['object_cache_active'];
        $type = (string) ($perf['object_cache_type'] ?? '');
        return $this->metric(
            'object_cache', 'objcache', $active, $active ? 'on' : 'off', $active ? 100 : null, ['type' => $type],
            ['active' => $active, 'type' => $type, 'dropin' => $perf['object_cache_dropin'] ?? false]
        );
    }

    /** El plugin solo ve otros plugins: el cache del servidor o del CDN no aparece aquí. */
    public function analyzePageCache(): ?array {
        $perf = $this->section('performance');
        if (!isset($perf['page_cache_likely'])) return null;
        $detected = (bool) $perf['page_cache_likely'];
        return $this->metric('page_cache', 'pagecache', $detected, $detected ? 'on' : 'off', $detected ? 100 : null, [], ['detected' => $detected]);
    }

    public function analyzeOpcache(): ?array {
        $enabled = $this->section('performance')['opcache_enabled'] ?? $this->section('environment')['opcache_enabled'] ?? null;
        if ($enabled === null) return null;
        $enabled = (bool) $enabled;
        return $this->metric('opcache', 'opcache', $enabled, $enabled ? 'on' : 'off', $enabled ? 100 : 60, [], ['enabled' => $enabled]);
    }

    /** GD e Imagick sirven por igual, incluso para WebP: solo se informa. */
    public function analyzeImageEditor(): ?array {
        $editor = (string) ($this->section('performance')['image_editor'] ?? '');
        if ($editor === '') return null;
        return $this->metric('image_editor', 'imgedit', $editor, 'any', null, ['editor' => str_ireplace(['WP_Image_Editor_', '_'], ['', ' '], $editor)], ['editor' => $editor]);
    }

    public function analyzePermalinks(): ?array {
        $perf = $this->section('performance');
        if (!isset($perf['permalink_structure'])) return null;
        $structure = trim((string) $perf['permalink_structure']);
        // WordPress guarda vacía la estructura simple (?p=123).
        $plain = $structure === '' || str_starts_with($structure, '/?');
        return $this->metric('permalinks', 'perm', $structure, $plain ? 'default' : 'custom', $plain ? 65 : 100, ['structure' => $structure], ['structure' => $structure]);
    }
}
