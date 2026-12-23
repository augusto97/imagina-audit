<?php
/**
 * Dominio registrable de un host ("www.tienda.com.co" → "tienda.com.co").
 *
 * Usa la Public Suffix List, porque "los dos últimos segmentos" falla con
 * org.co, edu.co, com.pa, com.gt y miles más: se terminaba consultando el
 * correo, el DNSSEC y el vencimiento de "com.co" en vez de los del cliente.
 */

class DomainName {
    private static ?array $rules = null;

    /** Dominio registrable, o null si el host es una IP o un sufijo público. */
    public static function registrable(string $host): ?string {
        return self::split($host)['domain'];
    }

    /**
     * ¿El sitio vive en un subdominio prestado (algo.wixsite.com,
     * algo.vercel.app)? Entonces el dominio, su correo y su vencimiento son
     * de la plataforma y no se le pueden atribuir al cliente.
     */
    public static function isHostedSubdomain(string $host): bool {
        return self::split($host)['private'];
    }

    /** ¿Los dos hosts son del mismo dueño (mismo dominio registrable)? */
    public static function sameSite(string $a, string $b): bool {
        $a = self::normalize($a);
        $b = self::normalize($b);
        if ($a === $b) return true;
        $domain = self::registrable($a);
        return $domain !== null && $domain === self::registrable($b);
    }

    private static function split(string $host): array {
        $host = self::normalize($host);
        $none = ['domain' => null, 'private' => false];
        if ($host === '' || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) return $none;

        $labels = explode('.', $host);
        [$icannLength, $privateLength] = [1, 0];
        // De más larga a más corta: gana la regla más específica.
        for ($i = 0, $n = count($labels); $i < $n; $i++) {
            $candidate = implode('.', array_slice($labels, $i));
            $wildcard = '*.' . implode('.', array_slice($labels, $i + 1));
            foreach (['icann', 'private'] as $kind) {
                $length = match (true) {
                    self::has($kind, "!$candidate") => $n - $i - 1,
                    self::has($kind, $candidate), $i + 1 < $n && self::has($kind, $wildcard) => $n - $i,
                    default => 0,
                };
                if ($kind === 'icann') $icannLength = max($icannLength, $length);
                else $privateLength = max($privateLength, $length);
            }
        }

        $private = $privateLength > $icannLength;
        $suffix = max($icannLength, $privateLength);
        if (count($labels) <= $suffix) return $none;
        return ['domain' => implode('.', array_slice($labels, -$suffix - 1)), 'private' => $private];
    }

    private static function has(string $kind, string $rule): bool {
        if (self::$rules === null) {
            $data = json_decode((string) @file_get_contents(dirname(__DIR__) . '/data/public-suffixes.json'), true) ?: [];
            foreach (['icann', 'private'] as $k) {
                self::$rules[$k] = array_flip(explode(' ', $data[$k] ?? ''));
            }
        }
        return isset(self::$rules[$kind][$rule]);
    }

    private static function normalize(string $host): string {
        $host = rtrim(strtolower($host), '.');
        return (string) preg_replace('/:\d+$/', '', $host);
    }
}
