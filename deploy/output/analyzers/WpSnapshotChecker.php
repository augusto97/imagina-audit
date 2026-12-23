<?php
/**
 * Base de los checkers del plugin wp-snapshot: lectura de secciones y armado
 * de métricas.
 *
 * Los textos siguen la forma wp_snapshot.<clave>.{name, display.<estado>,
 * desc.<estado>, recommend.<estado>, solution}. Si un estado tiene texto de
 * recomendación, se muestra; sin nota (null) es solo una sugerencia.
 */

abstract class WpSnapshotChecker {
    public function __construct(protected array $snapshot) {}

    protected function section(string $key): array {
        $data = $this->snapshot['sections'][$key]['data'] ?? [];
        return is_array($data) ? $data : [];
    }

    /** Check de seguridad que calculó el plugin: { label, value, status, note }. */
    protected function securityCheck(string $key): ?array {
        $check = $this->section('security')['checks'][$key] ?? null;
        return is_array($check) ? $check : null;
    }

    protected function metric(string $id, string $key, mixed $value, string $state, ?int $score, array $vars = [], array $details = []): array {
        $text = fn(string $part): string => self::text("$key.$part", $vars);
        return Scoring::createMetric(
            $id,
            $text('name'),
            $value,
            $text("display.$state") ?: $text('display'),
            $score,
            $text("desc.$state"),
            $text("recommend.$state"),
            $text('solution'),
            $details
        );
    }

    /** Texto traducido, o '' si esa clave no existe. */
    protected static function text(string $key, array $vars = []): string {
        return Translator::has("wp_snapshot.$key") ? Translator::t("wp_snapshot.$key", $vars) : '';
    }

    protected static function megabytes(int|float $bytes): float {
        return $bytes / 1048576;
    }

    /** Tamaño de php.ini en MB. null = desconocido, INF = sin límite. */
    protected static function iniMegabytes(string $value): ?float {
        if (trim($value) === '-1') return INF;
        if (!preg_match('/^\s*(\d+)\s*([gmk])?b?/i', $value, $m)) return null;
        $factor = ['g' => 1024, 'm' => 1, 'k' => 1 / 1024, '' => 1 / 1048576][strtolower($m[2] ?? '')];
        return (int) $m[1] * $factor;
    }
}
