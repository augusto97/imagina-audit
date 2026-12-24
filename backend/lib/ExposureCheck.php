<?php
/**
 * ExposureCheck — comprueba de verdad (no con avisos genéricos) si las
 * carpetas internas de la app se pueden descargar desde internet.
 *
 * Funciona igual con Apache, Nginx o LiteSpeed porque no lee la
 * configuración del servidor: deja un archivo de prueba con un token
 * aleatorio en cada carpeta interna y lo pide por HTTP a la propia URL
 * pública de la app, como lo haría cualquier visitante. Si el servidor
 * devuelve el token, esa carpeta está expuesta. También prueba el `.env` y las
 * carpetas donde viven la base SQLite, las copias de seguridad y los paquetes
 * de actualización, cada una con la extensión real de sus archivos: muchos
 * Nginx sirven los .gz y .zip sin pasar por Apache ni por su .htaccess.
 *
 * Los archivos de prueba se borran siempre (finally). El resultado se
 * cachea unas horas; el panel puede forzar una comprobación nueva.
 */
final class ExposureCheck
{
    /**
     * Carpetas que NUNCA deben servirse por HTTP. No incluye uploads/
     * (logos públicos), cron/ (la app llama a /cron/drain-queue.php por HTTP
     * para procesar la cola) ni locales/ (textos públicos).
     */
    public const PRIVATE_DIRS = ['storage', 'cache', 'logs', 'lib', 'config', 'data', 'database', 'analyzers'];

    private const CACHE_SECONDS = 6 * 3600;

    /**
     * Carpetas con datos que pueden caer dentro de la zona pública. La base
     * SQLite se guarda por defecto junto a la app (../imagina_audit_data): si la
     * app está en una subcarpeta del sitio, eso sigue siendo público.
     *
     * @return array<string, string[]> Carpeta absoluta => extensiones a probar.
     */
    public static function dataTargets(string $appRoot): array
    {
        $targets = [];
        $add = function (string $dir, string $ext) use (&$targets) {
            $targets[rtrim($dir, '/')][] = $ext;
        };
        $db = Database::sqlitePath();
        if ($db !== null) {
            self::protect(dirname($db), $appRoot);
            $add(dirname($db), '.db');
        }
        foreach (['.db.gz', '.sql.gz'] as $ext) $add(Backup::dir(), $ext);
        foreach (UpdateManager::candidateWorkDirs($appRoot) as $dir) {
            if (!is_dir($dir)) continue;
            self::protect($dir, $appRoot);
            $add($dir, '.zip');
        }
        return $targets;
    }

    /** Apache y LiteSpeed: cierra la carpeta de datos aunque esté fuera de la app. */
    public static function protect(string $dir, string $appRoot): void
    {
        $data = dirname($appRoot) . '/imagina_audit_data';
        if ($dir !== $data && !str_starts_with($dir, "$data/")) return;
        self::closeDir($data);
    }

    /** Escribe el .htaccess que cierra una carpeta a la web, si le falta. */
    public static function closeDir(string $dir): void
    {
        if (is_dir($dir) && !is_file("$dir/.htaccess")) {
            @file_put_contents("$dir/.htaccess", "# Datos internos: nunca por HTTP\nRequire all denied\n");
        }
    }

    /** ¿Parece la carpeta pública de un sitio? Por el nombre o por lo que contiene. */
    public static function looksPublic(string $dir): bool
    {
        if (in_array(strtolower(basename($dir)), ['public_html', 'htdocs', 'httpdocs', 'www', 'html', 'public', 'webroot'], true)) return true;
        foreach (['index.php', 'index.html', 'index.htm', 'wp-config.php'] as $file) {
            if (@is_file("$dir/$file")) return true;
        }
        return false;
    }

    /** ¿Hay una carpeta pública por encima? Otro dominio podría servir $dir. */
    private static function insidePublic(string $dir): bool
    {
        for ($up = dirname($dir); $up !== dirname($up); $up = dirname($up)) {
            if (self::looksPublic($up)) return true;
        }
        return false;
    }

    /**
     * URL con la que se pediría un archivo, o null si está fuera de la web.
     * $base es la URL de $appRoot.
     */
    public static function urlFor(string $path, string $appRoot, string $base): ?string
    {
        $under = function (string $root) use ($path): ?string {
            $root = rtrim($root, '/');
            return $root !== '' && str_starts_with($path, "$root/") ? substr($path, strlen($root)) : null;
        };
        if (($rel = $under($appRoot)) !== null) return $base . $rel;

        $prefix = rtrim((string) parse_url($base, PHP_URL_PATH), '/');
        $origin = $prefix === '' ? $base : substr($base, 0, -strlen($prefix));
        $roots = [];
        if ($prefix !== '' && str_ends_with($appRoot, $prefix)) $roots[] = substr($appRoot, 0, -strlen($prefix));
        if (!empty($_SERVER['DOCUMENT_ROOT'])) $roots[] = (string) $_SERVER['DOCUMENT_ROOT'];
        foreach ($roots as $root) {
            if (($rel = $under($root)) !== null) return $origin . $rel;
        }
        return null;
    }

    /**
     * @param array<string, string[]> $targets Ver dataTargets().
     * @return array{checkedAt:int, base:string, reachable:bool, server:string, exposed:string[], protected:string[], skipped:string[], unverified:string[], envExposed:bool, nginxSnippet:?string}
     */
    public static function run(string $appRoot, string $baseUrl, ?string $cacheFile = null, bool $force = false, array $targets = []): array
    {
        if (!$force && $cacheFile && is_file($cacheFile)) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && (time() - (int) ($cached['checkedAt'] ?? 0)) < self::CACHE_SECONDS && ($cached['base'] ?? '') === $baseUrl) {
                return $cached;
            }
        }

        $base = rtrim($baseUrl, '/');
        $probes = [];   // clave => [archivo, token, url, carpeta que se muestra]
        $skipped = [];
        $unverified = []; // dentro de la carpeta de otro sitio: no sabemos su dominio
        foreach (self::PRIVATE_DIRS as $dir) {
            $abs = "$appRoot/$dir";
            if (!is_dir($abs) || !is_writable($abs)) { $skipped[] = $dir; continue; }
            $token = bin2hex(random_bytes(16));
            $file = "$abs/imagina-probe-" . bin2hex(random_bytes(6)) . '.txt';
            if (@file_put_contents($file, $token) === false) { $skipped[] = $dir; continue; }
            $probes[$dir] = [$file, $token, "$base/$dir/" . basename($file), $dir];
        }
        foreach ($targets as $dir => $extensions) {
            foreach ($extensions as $ext) {
                $file = "$dir/imagina-probe-" . bin2hex(random_bytes(6)) . $ext;
                $url = self::urlFor($file, $appRoot, $base);
                if ($url === null && is_dir($dir) && self::insidePublic($dir)) $unverified[] = basename($dir);
                if ($url === null || !is_dir($dir) || !is_writable($dir)) continue; // fuera de la web: a salvo
                $token = bin2hex(random_bytes(16));
                if (@file_put_contents($file, $token) === false) continue;
                $label = trim(dirname((string) parse_url($url, PHP_URL_PATH)), '/');
                $probes["$dir$ext"] = [$file, $token, $url, $label];
            }
        }

        $result = [
            'checkedAt' => time(), 'base' => $base, 'reachable' => false, 'server' => '',
            'exposed' => [], 'protected' => [], 'skipped' => $skipped,
            'unverified' => array_values(array_unique($unverified)), 'envExposed' => false, 'nginxSnippet' => null,
        ];

        try {
            if (!function_exists('curl_multi_init')) return $result;
            $mh = curl_multi_init();
            $handles = [];
            $servers = [];
            $add = function (string $key, string $url) use ($mh, &$handles, &$servers) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10,
                    CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0,
                    CURLOPT_HTTPHEADER => ['Cache-Control: no-cache'],
                    CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$servers, $key) {
                        if (stripos($line, 'server:') === 0) $servers[$key] = trim(substr($line, 7));
                        return strlen($line);
                    },
                ]);
                curl_multi_add_handle($mh, $ch);
                $handles[$key] = $ch;
            };
            foreach ($probes as $key => [, , $url]) $add($key, $url);
            $add('.env', "$base/.env");

            do {
                $status = curl_multi_exec($mh, $running);
                if ($running) curl_multi_select($mh, 0.2);
            } while ($running && $status === CURLM_OK);

            foreach ($handles as $key => $ch) {
                $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                $body = (string) curl_multi_getcontent($ch);
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
                if ($code > 0) $result['reachable'] = true;
                if ($key === '.env') {
                    // Expuesto si devuelve algo con forma de .env (no guardamos el contenido).
                    $result['envExposed'] = $code === 200 && preg_match('/^\s*[A-Z][A-Z0-9_]*\s*=/m', $body) === 1;
                    continue;
                }
                $list = $code === 200 && trim($body) === $probes[$key][1] ? 'exposed' : ($code > 0 ? 'protected' : 'skipped');
                $result[$list][] = $probes[$key][3];
            }
            curl_multi_close($mh);
            // Una carpeta con varias extensiones está expuesta si lo está alguna.
            $result['exposed'] = array_values(array_unique($result['exposed']));
            foreach (['protected', 'skipped'] as $list) {
                $result[$list] = array_values(array_unique(array_diff($result[$list], $result['exposed'])));
            }
            $result['server'] = self::serverName($servers);
        } finally {
            foreach ($probes as [$file]) @unlink($file);
        }

        if ($result['exposed'] || $result['envExposed']) {
            // `^~` gana a las reglas por extensión que sirven archivos estáticos.
            $prefix = rtrim((string) parse_url($base, PHP_URL_PATH), '/');
            $paths = array_map(fn($d) => "$prefix/$d/", self::PRIVATE_DIRS);
            foreach ($result['exposed'] as $label) {
                $covered = array_filter($paths, fn($p) => str_starts_with("/$label/", $p) || str_starts_with("$prefix/$label/", $p));
                if (!$covered) $paths[] = "/$label/";
            }
            $result['nginxSnippet'] = implode("\n", array_map(fn($p) => "location ^~ $p { deny all; return 403; }", $paths))
                . "\nlocation ~ /\\.env { deny all; return 403; }";
        }
        if ($cacheFile) {
            @file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_SLASHES));
        }
        return $result;
    }

    private static function serverName(array $headers): string
    {
        $raw = strtolower(implode(' ', $headers) . ' ' . ($_SERVER['SERVER_SOFTWARE'] ?? ''));
        foreach (['openlitespeed' => 'OpenLiteSpeed', 'litespeed' => 'LiteSpeed', 'nginx' => 'Nginx', 'apache' => 'Apache', 'cloudflare' => 'Cloudflare'] as $needle => $label) {
            if (str_contains($raw, $needle)) return $label;
        }
        return $headers ? (string) reset($headers) : '';
    }
}
