<?php
/**
 * Checks del snapshot sobre base de datos, tareas programadas, medios y
 * estructura del contenido.
 *
 * El volumen por sí solo no es un fallo: una tienda grande tiene una base
 * grande. Solo puntúa lo que se sabe que frena el sitio (autoload, MyISAM) o
 * que no está funcionando (tareas atrasadas); la limpieza se sugiere.
 */

class WpSnapshotDatabaseChecker extends WpSnapshotChecker {
    /** WordPress (Salud del sitio) avisa desde este tamaño de autoload. */
    private const AUTOLOAD_LIMIT_KB = 800;

    public function analyzeDbSize(): ?array {
        $db = $this->section('database');
        $size = (int) ($db['total_db_size'] ?? 0);
        if ($size === 0) return null;

        $tables = array_values(array_filter((array) ($db['tables'] ?? []), 'is_array'));
        usort($tables, fn($a, $b) => ($b['total_size'] ?? 0) <=> ($a['total_size'] ?? 0));
        $vars = ['size' => $db['total_db_size_human'] ?? round(self::megabytes($size)) . ' MB', 'rows' => (int) ($db['total_rows'] ?? 0), 'tables' => (int) ($db['total_tables'] ?? 0)];
        $large = self::megabytes($size) > 1024;
        return $this->metric('db_size', 'dbsize', $vars['size'], $large ? 'large' : 'ok', $large ? null : 100, $vars, [
            'totalSize' => $size, 'humanSize' => $vars['size'], 'totalRows' => $vars['rows'], 'totalTables' => $vars['tables'],
            'topTables' => array_map([self::class, 'table'], array_slice($tables, 0, 10)),
        ]);
    }

    private static function table(array $table): array {
        return [
            'name' => $table['name'] ?? '?',
            'rows' => (int) ($table['rows'] ?? 0),
            'sizeMb' => round(self::megabytes((int) ($table['total_size'] ?? 0)), 1),
            'engine' => $table['engine'] ?? '',
        ];
    }

    public function analyzeAutoload(): ?array {
        $db = $this->section('database');
        $size = (int) ($db['autoload_size'] ?? 0);
        if ($size === 0) return null;
        $kb = $size / 1024;
        $score = match (true) {
            $kb < self::AUTOLOAD_LIMIT_KB => 100,
            $kb < 2048 => 75,
            $kb < 5120 => 60,
            default => 50,
        };
        $vars = ['size' => $db['autoload_size_human'] ?? round($kb) . ' KB', 'count' => (int) ($db['autoloaded_options'] ?? 0)];
        return $this->metric('db_autoload', 'dbautoload', $vars['size'], $score === 100 ? 'ok' : 'bad', $score, $vars, ['size' => $size, 'human' => $vars['size'], 'count' => $vars['count']]);
    }

    public function analyzeDbEngine(): ?array {
        $tables = array_filter((array) ($this->section('database')['tables'] ?? []), fn($t) => strcasecmp((string) ($t['engine'] ?? ''), 'myisam') === 0);
        $count = count($tables);
        if ($count === 0) return null;
        return $this->metric('db_engine', 'dbengine', $count, 'myisam', $count <= 2 ? 78 : 65, ['count' => $count], ['count' => $count, 'tables' => array_slice(array_map([self::class, 'table'], array_values($tables)), 0, 15)]);
    }

    public function analyzeRevisions(): ?array {
        return $this->leftovers('db_revisions', 'dbrev', 'revisions_count', 2000);
    }

    public function analyzeTransients(): ?array {
        return $this->leftovers('db_transients', 'dbtrans', 'transients_count', 5000);
    }

    public function analyzeOrphanedMeta(): ?array {
        return $this->leftovers('db_orphaned_meta', 'dbmeta', 'orphaned_postmeta', 1000);
    }

    /** Restos acumulados: ocupan espacio pero casi nunca frenan el sitio, así que no restan. */
    private function leftovers(string $id, string $key, string $field, int $many): ?array {
        $count = (int) ($this->section('database')[$field] ?? 0);
        if ($count === 0) return null;
        return $this->metric($id, $key, $count, $count >= $many ? 'many' : 'ok', null, ['count' => $count], ['count' => $count]);
    }

    public function analyzeCron(): ?array {
        $cron = $this->section('cron');
        if (!isset($cron['total_events'])) return null;
        $total = (int) $cron['total_events'];
        $overdue = (int) ($cron['overdue_count'] ?? 0);
        $external = (bool) ($cron['wp_cron_disabled'] ?? false);
        // Un par de tareas en espera es normal: WordPress las corre con la siguiente visita.
        [$state, $score] = match (true) {
            $overdue < 5 => ['ok', 100],
            $overdue < 20 => [$external ? 'overdue_external' : 'overdue', 72],
            default => [$external ? 'overdue_external' : 'overdue', 58],
        };
        $hooks = array_values(array_unique(array_filter(array_column((array) ($cron['events'] ?? []), 'hook'))));
        return $this->metric('cron_status', 'cron', $overdue, $state, $score, ['total' => $total, 'overdue' => $overdue], [
            'total' => $total, 'overdue' => $overdue, 'wpCronDisabled' => $external,
            'alternate' => (bool) ($cron['alternate_cron'] ?? false), 'hooks' => array_slice($hooks, 0, 20),
        ]);
    }

    /** El peso de la biblioteca no hace lento al sitio: se sirve solo lo que pide cada página. */
    public function analyzeMedia(): ?array {
        $media = $this->section('media');
        $count = (int) ($media['total_attachments'] ?? 0);
        $size = (int) ($media['upload_dir_size'] ?? 0);
        if ($count === 0 && $size === 0) return null;
        $groups = [];
        foreach ((array) ($media['mime_summary'] ?? []) as $group => $info) {
            if (is_array($info)) $groups[] = ['group' => $group, 'count' => (int) ($info['count'] ?? 0), 'sizeMb' => round(self::megabytes((int) ($info['size'] ?? 0)), 1)];
        }
        $human = $media['upload_dir_size_human'] ?? round(self::megabytes($size)) . ' MB';
        return $this->metric('media_library', 'media', $count, self::megabytes($size) > 5120 ? 'large' : 'ok', null, ['count' => $count, 'size' => $human], ['count' => $count, 'size' => $size, 'humanSize' => $human, 'mimeSummary' => $groups]);
    }

    public function analyzePostTypes(): ?array {
        $types = $this->section('post_types');
        $total = (int) ($types['total_post_types'] ?? 0);
        if ($total === 0) return null;
        $custom = (int) ($types['custom_count'] ?? 0);
        $list = array_filter((array) ($types['post_types'] ?? []), fn($p) => !($p['is_builtin'] ?? true));
        return $this->metric('custom_post_types', 'cpt', $custom, $custom ? 'custom' : 'none', null, ['custom' => $custom, 'total' => $total], [
            'total' => $total, 'custom' => $custom,
            'customTypes' => array_map(fn($p) => [
                'slug' => $p['slug'] ?? '?', 'label' => $p['label'] ?? '', 'public' => (bool) ($p['is_public'] ?? false),
                'hasArchive' => (bool) ($p['has_archive'] ?? false), 'inRest' => (bool) ($p['show_in_rest'] ?? false),
            ], array_slice(array_values($list), 0, 15)),
        ]);
    }

    /** Tener muchas rutas REST es normal: cada plugin moderno añade las suyas. */
    public function analyzeRestApi(): ?array {
        $rest = $this->section('rest_api');
        $total = (int) ($rest['total_routes'] ?? 0);
        if ($total === 0) return null;
        $namespaces = (array) ($rest['namespaces'] ?? []);
        $top = [];
        foreach ((array) ($rest['by_namespace'] ?? []) as $namespace => $info) {
            $top[] = ['namespace' => $namespace, 'routes' => is_array($info) ? (int) ($info['count'] ?? count($info)) : (int) $info];
        }
        usort($top, fn($a, $b) => $b['routes'] <=> $a['routes']);
        return $this->metric('rest_api_routes', 'restroutes', $total, 'any', null, ['total' => $total, 'namespaces' => count($namespaces)], ['total' => $total, 'namespaces' => $namespaces, 'topNamespaces' => array_slice($top, 0, 10)]);
    }
}
