<?php
/**
 * Lo que una instalación de WordPress deja ver y no debería: usuarios,
 * XML-RPC, errores de PHP y archivos con datos sensibles.
 *
 * Cada check mira el contenido de la respuesta, nunca solo el código 200:
 * muchos servidores responden 200 a cualquier dirección.
 */

class WpExposureChecker {
    /** Copias de wp-config.php que dejan los editores y las migraciones. */
    private const SITE_FILES = [
        '/wp-config.php.bak', '/wp-config.php.old', '/wp-config.php.save', '/wp-config.php~',
        '/wp-config.php.orig', '/wp-config.php.txt', '/wp-config.bak', '/wp-config.old',
        '/wp-config.txt', '/.wp-config.php.swp', '/wp-content/debug.log',
    ];
    private const ROOT_FILES = ['/.env', '/debug.log', '/error_log', '/backup.zip', '/backup.sql', '/database.sql', '/dump.sql', '/backup.tar.gz'];
    public const SAMPLE_BYTES = 4096;

    public function __construct(private SiteUrls $urls) {}

    /** Direcciones que se piden junto al resto de la página. */
    public static function requests(SiteUrls $urls): array {
        return [$urls->rest('wp/v2/users'), "{$urls->wpHome}/?author=1", "{$urls->wpSite}/xmlrpc.php"];
    }

    /** Archivos sensibles: se piden al final porque algunos firewalls bloquean al verlos. */
    public static function sensitiveUrls(SiteUrls $urls): array {
        $files = [];
        foreach (self::SITE_FILES as $path) $files[$path] = $urls->wpSite . $path;
        foreach (self::ROOT_FILES as $path) $files[$path] = $urls->origin . $path;
        $domain = preg_replace('/^www\./', '', (string) parse_url($urls->origin, PHP_URL_HOST));
        foreach (["/$domain.zip", "/$domain.sql"] as $path) $files[$path] = $urls->origin . $path;
        return $files;
    }

    public static function fetchSensitive(SiteUrls $urls): array {
        return Fetcher::multiGet(self::sensitiveUrls($urls), 5, false, self::SAMPLE_BYTES);
    }

    /** Nombres de usuario visibles (REST API y /?author=1): un solo problema, una sola métrica. */
    public function checkUsers(): array {
        [$rest, $author] = array_values(Fetcher::multiGet([$this->urls->rest('wp/v2/users'), "{$this->urls->wpHome}/?author=1"], 6));

        $users = [];
        $via = [];
        $list = $rest['statusCode'] === 200 ? json_decode($rest['body'], true) : null;
        foreach (is_array($list) ? $list : [] as $user) {
            if (is_array($user) && isset($user['id'], $user['slug'])) $users[] = (string) $user['slug'];
        }
        if ($users) $via[] = 'REST API';

        $slug = null;
        if ($author['statusCode'] >= 300 && $author['statusCode'] < 400) {
            $location = (string) parse_url($author['headers']['location'] ?? '', PHP_URL_PATH);
            if (preg_match('#/author/([^/]+)/?$#i', $location, $m)) $slug = PageLoader::toUtf8(rawurldecode($m[1]), '');
        } elseif ($author['statusCode'] === 200 && preg_match('/<body[^>]+class=["\'][^"\']*\bauthor author-([\w.\-]+) author-\d+\b/i', $author['body'], $m)) {
            // La página de autor lleva el usuario en la clase del <body>. Un
            // enlace suelto a /author/ en la portada no demuestra nada.
            $slug = $m[1];
        }
        if ($slug !== null) {
            $users[] = $slug;
            $via[] = '/?author=1';
        }
        $users = array_values(array_unique($users));

        if (!$users) {
            $checked = Fetcher::conclusive($rest) && Fetcher::conclusive($author);
            return $this->metric('user_enumeration', 'user_enum', false, $checked ? 100 : null, $checked ? 'safe' : 'unknown');
        }

        // "admin" es el primer usuario que prueba cualquier ataque de fuerza bruta.
        $predictable = array_values(array_intersect(array_map('strtolower', $users), ['admin', 'administrator', 'administrador', 'root', 'webmaster']));
        $shown = implode(', ', array_slice($users, 0, 3)) . (count($users) > 3 ? '…' : '');
        return $this->metric(
            'user_enumeration', 'user_enum', true, $predictable ? 55 : 70, $predictable ? 'admin' : 'exposed',
            ['username' => $shown, 'via' => implode(' / ', $via), 'admin' => $predictable[0] ?? ''],
            ['username' => $users[0], 'users' => array_slice($users, 0, 10), 'via' => $via]
        );
    }

    public function checkXmlRpc(): array {
        $response = Fetcher::get("{$this->urls->wpSite}/xmlrpc.php", 6, false, 0);
        // El propio WordPress lo dice con esta frase; un 200 o 405 a secas no prueba nada.
        $active = stripos($response['body'], 'XML-RPC server accepts POST requests only') !== false;
        // Algunos servidores rechazan la visita normal y sí atienden las órdenes,
        // que es lo que usa un atacante. Se pide solo la lista de funciones.
        if (!$active && $response['statusCode'] === 405) {
            $response = Fetcher::post(
                "{$this->urls->wpSite}/xmlrpc.php",
                '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName></methodCall>',
                6
            );
            $active = str_contains($response['body'], '<string>wp.getUsersBlogs</string>');
        }
        if (!$active && !Fetcher::conclusive($response)) return $this->metric('xmlrpc_active', 'xmlrpc', null, null, 'unknown');
        return $this->metric('xmlrpc_active', 'xmlrpc', $active, $active ? 75 : 100, $active ? 'active' : 'inactive');
    }

    public function checkPhpErrors(): array {
        $found = self::phpErrors($this->urls->html);
        $fatal = array_filter($found, fn($e) => preg_match('/fatal|parse/i', $e['type']));
        $first = $found[0] ?? ['type' => '', 'file' => ''];
        return $this->metric(
            'debug_mode', 'debug', $found !== [], !$found ? 100 : ($fatal ? 20 : 45), $found ? 'visible' : 'hidden',
            ['type' => $first['type'], 'file' => $first['file'], 'count' => count($found)],
            ['errors' => array_slice($found, 0, 5)]
        );
    }

    /**
     * Errores que PHP imprimió en la página. Formato real de PHP:
     *   <br /> <b>Warning</b>:  mensaje in <b>/ruta/archivo.php</b> on line <b>12</b><br />
     * Los ejemplos dentro de <pre>, <code> o <textarea> son contenido, no errores.
     */
    public static function phpErrors(string $html): array {
        $html = HtmlParser::withoutBlocks($html, ['pre', 'code', 'textarea', 'script']);
        $types = '(Fatal error|Parse error|Recoverable fatal error|Warning|Notice|Deprecated)';
        $errors = [];
        preg_match_all("#<b>$types</b>:\\s+(.{3,1500}?)\\s+in\\s+<b>((?:/|[A-Z]:[\\\\/])[^<]+)</b>\\s+on\\s+line\\s+<b>(\\d+)</b>#is", $html, $m, PREG_SET_ORDER);
        // Con html_errors=Off sale como texto plano y por delante del documento.
        if (!$m) {
            preg_match_all("#^\\s*(?:PHP )?$types:\\s+(.{3,1500}?)\\s+in\\s+((?:/|[A-Z]:[\\\\/])\\S+)\\s+on\\s+line\\s+(\\d+)#im", (string) stristr($html, '<html', true), $m, PREG_SET_ORDER);
        }
        foreach ($m as $e) {
            $errors[] = ['type' => $e[1], 'message' => mb_substr(trim(strip_tags($e[2])), 0, 200), 'file' => trim($e[3]), 'line' => (int) $e[4]];
        }
        if (preg_match('#<(?:p|div)[^>]{0,200}class=["\']wpdberror["\'][^>]{0,200}>(.{5,500}?)</#is', $html, $e)) {
            $errors[] = ['type' => 'WordPress database error', 'message' => mb_substr(trim(strip_tags($e[1])), 0, 200), 'file' => 'wp-includes/class-wpdb.php', 'line' => 0];
        }
        return $errors;
    }

    public function checkSensitiveFiles(): array {
        $found = [];
        $onlyLogs = true;
        $responses = self::fetchSensitive($this->urls);
        $answered = Fetcher::conclusive(...array_values($responses));
        foreach ($responses as $path => $response) {
            $kind = $response['statusCode'] === 200 ? self::sensitiveKind($path, $response['body']) : null;
            if ($kind === null) continue;
            $found[] = $path;
            if ($kind !== 'log') $onlyLogs = false;
        }
        if (!$found) {
            return $this->metric('sensitive_files', 'sensitive', 0, $answered ? 100 : null, $answered ? 'none' : 'unknown', [], ['files' => []]);
        }
        return $this->metric(
            'sensitive_files', 'sensitive', count($found), $onlyLogs ? 40 : 0, $onlyLogs ? 'logs' : 'exposed',
            ['count' => count($found), 'list' => implode(', ', $found)],
            ['files' => $found]
        );
    }

    /** Qué hay de verdad en el archivo: 'secrets', 'backup', 'log' o null si no es lo que dice. */
    public static function sensitiveKind(string $path, string $body): ?string {
        // Una página HTML nunca es una copia de seguridad ni un .env.
        if ($body === '' || preg_match('/^\s*<(?:!doctype|html|head|body|\?xml)/i', $body)) return null;
        return match (true) {
            str_ends_with($path, '.swp') => str_starts_with($body, 'b0VIM') ? 'secrets' : null,
            str_contains($path, 'wp-config') => preg_match('/define\s*\(\s*[\'"](?:DB_\w+|AUTH_KEY)|DB_PASSWORD/', $body) ? 'secrets' : null,
            str_ends_with($path, '/.env') => preg_match('/^\s*(?:export\s+)?[A-Z][A-Z0-9_]{2,}\s*=/m', $body) ? 'secrets' : null,
            str_ends_with($path, '.zip') => str_starts_with($body, "PK\x03\x04") ? 'backup' : null,
            str_ends_with($path, '.tar.gz') => str_starts_with($body, "\x1f\x8b") ? 'backup' : null,
            str_ends_with($path, '.sql') => preg_match('/^(?:--|\/\*).*(?:dump|MySQL|MariaDB|phpMyAdmin)|^\s*(?:CREATE TABLE|INSERT INTO|DROP TABLE)\b/mi', $body) ? 'backup' : null,
            default => preg_match('/PHP (?:Fatal error|Parse error|Warning|Notice|Deprecated)\s*:|^\[\d{2}-\w{3}-\d{4} \d{2}:\d{2}:\d{2}[^\]]*\]|WordPress database error|PHP Stack trace:/m', $body) ? 'log' : null,
        };
    }

    private function metric(string $id, string $key, mixed $value, ?int $score, string $state, array $vars = [], array $details = []): array {
        $bad = $score !== null && $score < 100;
        return Scoring::createMetric(
            $id,
            Translator::t("wordpress.$key.name"),
            $value,
            Translator::t("wordpress.$key.display.$state", $vars),
            $score,
            Translator::t("wordpress.$key.desc.$state", $vars),
            $bad ? Translator::t("wordpress.$key.recommendation", $vars) : '',
            Translator::t("wordpress.$key.solution"),
            $details
        );
    }
}
