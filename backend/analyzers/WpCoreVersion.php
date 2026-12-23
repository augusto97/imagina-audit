<?php
/**
 * Versiones vigentes de WordPress según wordpress.org.
 *
 * Se consulta el mismo servicio que usan las instalaciones de WordPress para
 * saber si hay actualizaciones. Si no responde se usa la última respuesta
 * buena (hasta 30 días); si tampoco hay, el resultado es null y el informe
 * dice "no verificable" en vez de comparar con un número inventado.
 */

class WpCoreVersion {
    private const URL = 'https://api.wordpress.org/core/version-check/1.7/';

    /** Consulta para precargar junto al resto de servicios. */
    public static function spec(): array {
        return ['url' => self::URL, 'cache' => 'wp_core_versions', 'ttl' => 86400];
    }

    /** Última versión estable, o null si no se puede saber. */
    public static function latest(): ?string {
        return self::versions()[0] ?? null;
    }

    /** Última versión de la misma rama (6.7.x → 6.7.4), o null si no se sabe. */
    public static function latestInBranch(string $version): ?string {
        $branch = self::branch($version);
        foreach (self::versions() as $candidate) {
            if (self::branch($candidate) === $branch) return $candidate;
        }
        return null;
    }

    /**
     * Estado de una versión instalada frente a las publicadas.
     *
     * @return array{state: string, score: ?int, latest: ?string, patch: ?string} state:
     *   'unknown' (no se conoce la instalada), 'no_reference' (wordpress.org no
     *   respondió), 'current', 'old_branch' (rama anterior con todos sus
     *   parches) u 'outdated' (le faltan parches de seguridad)
     */
    public static function assess(?string $version): array {
        $latest = self::latest();
        $result = ['state' => 'unknown', 'score' => null, 'latest' => $latest, 'patch' => null];
        if ($version === null || $version === '') return $result;
        if ($latest === null) return ['state' => 'no_reference'] + $result;
        if (version_compare($version, $latest, '>=')) return ['state' => 'current', 'score' => 100] + $result;

        // Una rama anterior que recibe parches de seguridad no es lo mismo que
        // una instalación sin parches.
        $patch = self::latestInBranch($version);
        $behind = (int) round(((float) self::branch($latest) - (float) self::branch($version)) * 10);
        if ($patch !== null && version_compare($version, $patch, '>=')) {
            return ['state' => 'old_branch', 'score' => $behind <= 1 ? 80 : ($behind <= 3 ? 72 : 60), 'patch' => $patch] + $result;
        }
        return ['state' => 'outdated', 'score' => $behind <= 0 ? 70 : ($behind <= 3 ? 60 : 50), 'patch' => $patch] + $result;
    }

    /** Rama de una versión: "6.7.2" → "6.7". */
    public static function branch(string $version): string {
        return implode('.', array_slice(explode('.', $version . '.0'), 0, 2));
    }

    /** Versiones publicadas, de mayor a menor (la más nueva de cada rama). */
    private static function versions(): array {
        $versions = self::parse(RemoteJson::one(self::spec())['data']);
        if (Fetcher::isFaked()) return $versions;

        $cache = new Cache();
        if ($versions) {
            if ($cache->getByName('wp_core_versions_last') !== $versions) {
                $cache->setByName('wp_core_versions_last', $versions, 30 * 86400);
            }
            return $versions;
        }
        $last = $cache->getByName('wp_core_versions_last');
        return is_array($last) ? $last : [];
    }

    private static function parse(?array $data): array {
        $versions = [];
        foreach ($data['offers'] ?? [] as $offer) {
            $version = (string) ($offer['version'] ?? '');
            if (preg_match('/^\d+\.\d+(\.\d+)?$/', $version)) $versions[$version] = true;
        }
        $versions = array_map('strval', array_keys($versions));
        usort($versions, fn($a, $b) => version_compare($b, $a));
        return $versions;
    }
}
