<?php
/**
 * Guías de solución: cómo arreglar, paso a paso, lo que encuentra el informe.
 *
 * Vienen con la app en data/guides/{idioma}.md. El admin puede reescribirlas; su
 * versión se guarda en la tabla `guides` y manda sobre la original, también
 * después de actualizar la app.
 */
final class Guides {

    public const MAX_LENGTH = 20000;

    /** Comprobaciones que ya no existen pero siguen en informes guardados. */
    private const LEGACY = [
        'rest_api_exposed' => 'user_enumeration', 'rest_api_enumeration' => 'user_enumeration', 'default_admin_user' => 'user_enumeration',
        'hsts_preload' => 'security_headers', 'php_exposed' => 'exposed_headers',
    ];

    /** @var array<string, array<string, array{id:string, metrics:string[], body:string}>> */
    private static array $files = [];

    /** Las guías que trae la app. Sin archivo para el idioma, las del idioma base. */
    private static function shipped(string $lang): array {
        if (isset(self::$files[$lang])) return self::$files[$lang];
        $path = fn(string $l) => dirname(__DIR__) . "/data/guides/$l.md";
        $file = preg_match('/^[a-z]{2}(-[A-Za-z]{2,4})?$/', $lang) && is_file($path($lang)) ? $path($lang) : $path('en');

        $out = [];
        // Una almohadilla con solo identificadores abre guía; las de los bloques de código no cumplen eso.
        $parts = preg_split('/^# ([a-z0-9_]+(?: [a-z0-9_]+)*)$/m', (string) file_get_contents($file), -1, PREG_SPLIT_DELIM_CAPTURE);
        for ($i = 1; $i + 1 < count($parts); $i += 2) {
            $metrics = explode(' ', $parts[$i]);
            $out[$metrics[0]] = ['id' => $metrics[0], 'metrics' => $metrics, 'body' => trim($parts[$i + 1])];
        }
        return self::$files[$lang] = $out;
    }

    /** @return array<string, array{id:string, metrics:string[], body:string, original:string, custom:bool, updatedAt:?string}> */
    public static function all(string $lang): array {
        $custom = [];
        foreach (Database::getInstance()->query('SELECT metric_id, body, updated_at FROM guides WHERE lang = ?', [$lang]) as $row) {
            $custom[$row['metric_id']] = $row;
        }
        return array_map(fn(array $g) => [
            'id' => $g['id'], 'metrics' => $g['metrics'], 'original' => $g['body'],
            'body' => $custom[$g['id']]['body'] ?? $g['body'],
            'custom' => isset($custom[$g['id']]),
            'updatedAt' => $custom[$g['id']]['updated_at'] ?? null,
        ], self::shipped($lang));
    }

    /** Para el informe: qué guía corresponde a cada comprobación. */
    public static function forReport(string $lang): array {
        $bodies = $byMetric = [];
        foreach (self::all($lang) as $id => $guide) {
            if (trim($guide['body']) === '') continue;  // el admin la dejó vacía: no se muestra
            $bodies[$id] = $guide['body'];
            foreach ($guide['metrics'] as $metric) $byMetric[$metric] = $id;
        }
        foreach (self::LEGACY as $old => $id) {
            if (isset($bodies[$id])) $byMetric[$old] = $id;
        }
        return ['guides' => $bodies, 'metrics' => $byMetric];
    }

    /** Guarda la versión del admin. Si es igual a la original, vuelve a seguirla. */
    public static function save(string $id, string $lang, string $body): bool {
        $shipped = self::shipped($lang)[$id] ?? null;
        if ($shipped === null) return false;
        $body = trim(str_replace("\r\n", "\n", $body));
        if ($body === $shipped['body']) {
            self::reset($id, $lang);
            return true;
        }
        Database::getInstance()->upsert('guides', [
            'metric_id' => $id, 'lang' => $lang, 'body' => mb_substr($body, 0, self::MAX_LENGTH), 'updated_at' => date('Y-m-d H:i:s'),
        ], ['metric_id', 'lang']);
        return true;
    }

    public static function reset(string $id, string $lang): void {
        Database::getInstance()->execute('DELETE FROM guides WHERE metric_id = ? AND lang = ?', [$id, $lang]);
    }
}
