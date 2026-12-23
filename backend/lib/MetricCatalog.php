<?php
/**
 * Lista de comprobaciones que hace la app, con su nombre en el idioma actual.
 * La lista vive en data/metrics-catalog.json; una prueba comprueba que coincide
 * con lo que emiten los analizadores.
 */
final class MetricCatalog {

    private static ?array $modules = null;

    /** @return array<string, array<string, string>> área → comprobación → grupo de textos */
    private static function raw(): array {
        return self::$modules ??= json_decode((string) file_get_contents(dirname(__DIR__) . '/data/metrics-catalog.json'), true)['modules'] ?? [];
    }

    /** @return array<string, array{name:string, metrics:array<int, array{id:string, name:string}>}> */
    public static function all(): array {
        $out = [];
        foreach (self::raw() as $module => $metrics) {
            $out[$module] = ['name' => Translator::t("modules.$module.name"), 'metrics' => []];
            foreach ($metrics as $id => $key) $out[$module]['metrics'][] = ['id' => $id, 'name' => Translator::t("$key.name")];
        }
        return $out;
    }

    /** Nombre en el idioma actual, o null si ya no existe esa comprobación. */
    public static function name(string $module, string $metric): ?string {
        $key = self::raw()[$module][$metric] ?? null;
        return $key === null ? null : Translator::t("$key.name");
    }

    public static function moduleOf(string $metric): ?string {
        foreach (self::raw() as $module => $metrics) {
            if (isset($metrics[$metric])) return $module;
        }
        return null;
    }
}
