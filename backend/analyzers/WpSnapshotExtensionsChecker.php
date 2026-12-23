<?php
/**
 * Checks del snapshot sobre plugins y temas.
 *
 * Cada plugin trae { file, name, version, is_active, has_update,
 * update_version, auto_update, ... }.
 */

class WpSnapshotExtensionsChecker extends WpSnapshotChecker {
    /** Con menos plugins ni se menciona la cantidad. */
    private const MANY_PLUGINS = 30;

    /** Lista de plugins, o null si el snapshot no la trae. */
    private function plugins(): ?array {
        $list = $this->section('plugins')['plugins'] ?? null;
        return is_array($list) && $list ? array_values(array_filter($list, 'is_array')) : null;
    }

    private static function describe(array $plugin): array {
        return [
            'name' => $plugin['name'] ?? $plugin['file'] ?? '?',
            'slug' => explode('/', (string) ($plugin['file'] ?? ''))[0],
            'author' => $plugin['author'] ?? '',
        ];
    }

    public function analyzePluginsOutdated(): ?array {
        $plugins = $this->plugins();
        if ($plugins === null) return null;

        $outdated = [];
        $penalty = 0;
        foreach ($plugins as $p) {
            if (!($p['has_update'] ?? false)) continue;
            $current = (string) ($p['version'] ?? '?');
            $update = (string) ($p['update_version'] ?? '?');
            $active = (bool) ($p['is_active'] ?? false);
            $outdated[] = self::describe($p) + ['current' => $current, 'update' => $update, 'active' => $active, 'autoUpdate' => (bool) ($p['auto_update'] ?? false)];
            // Lo mismo que en el módulo de WordPress: pesa más un cambio de versión mayor.
            $penalty += $active ? ((int) $current < (int) $update ? 15 : 8) : 4;
        }
        $total = count($plugins);
        $vars = ['total' => $total, 'outdated' => count($outdated), 'active' => count(array_filter($outdated, fn($p) => $p['active']))];
        return $this->metric(
            'plugins_outdated', 'pluginsout', count($outdated), $outdated ? 'bad' : 'ok', max(50, 100 - $penalty), $vars,
            ['total' => $total, 'updateAvailable' => count($outdated), 'outdated' => $outdated]
        );
    }

    public function analyzePluginsInactive(): ?array {
        $plugins = $this->plugins();
        if ($plugins === null) return null;
        $inactive = array_values(array_filter($plugins, fn($p) => !($p['is_active'] ?? false)));
        $count = count($inactive);
        $list = array_map(fn($p) => self::describe($p) + ['version' => $p['version'] ?? '?', 'hasUpdate' => (bool) ($p['has_update'] ?? false)], $inactive);
        $score = match (true) {
            $count === 0 => 100,
            $count <= 2 => 85,
            $count <= 5 => 75,
            default => 65,
        };
        return $this->metric('plugins_inactive', 'pluginsinact', $count, $count ? 'bad' : 'ok', $score, ['count' => $count], ['count' => $count, 'list' => $list]);
    }

    /** La cantidad no dice si el sitio es lento: importa qué hace cada plugin. */
    public function analyzePluginOverload(): ?array {
        $plugins = $this->plugins();
        $active = count(array_filter($plugins ?? [], fn($p) => $p['is_active'] ?? false));
        if ($active < self::MANY_PLUGINS) return null;
        return $this->metric('plugin_overload', 'overload', $active, 'many', null, ['count' => $active], ['activeCount' => $active, 'total' => count($plugins)]);
    }

    /** Actualizar a mano y probando antes también es correcto: solo se informa. */
    public function analyzeAutoUpdatePlugins(): ?array {
        $active = array_filter($this->plugins() ?? [], fn($p) => $p['is_active'] ?? false);
        if (!$active) return null;
        $manual = array_filter($active, fn($p) => !($p['auto_update'] ?? false));
        $withAuto = count($active) - count($manual);
        return $this->metric(
            'plugins_auto_update', 'pluginsauto', $withAuto, $manual ? 'some' : 'all', null,
            ['withAuto' => $withAuto, 'total' => count($active)],
            ['withAutoUpdate' => $withAuto, 'total' => count($active), 'withoutAutoUpdate' => array_slice(array_map(fn($p) => $p['name'] ?? '?', array_values($manual)), 0, 15)]
        );
    }

    public function analyzeMuPluginsDropins(): ?array {
        $plugins = $this->section('plugins');
        $groups = ['mu-plugin' => (array) ($plugins['mu_plugins'] ?? []), 'dropin' => (array) ($plugins['dropins'] ?? [])];
        $items = [];
        foreach ($groups as $type => $list) {
            foreach ($list as $p) $items[] = ['type' => $type, 'name' => $p['name'] ?? $p['file'] ?? '?', 'version' => $p['version'] ?? '', 'author' => $p['author'] ?? ''];
        }
        if (!$items) return null;
        return $this->metric(
            'mu_plugins_dropins', 'mudrop', count($items), 'found', null,
            ['mu' => count($groups['mu-plugin']), 'drop' => count($groups['dropin']), 'total' => count($items)],
            ['mu' => $groups['mu-plugin'], 'dropins' => $groups['dropin'], 'items' => $items]
        );
    }

    /** No tener tema hijo no es un fallo: solo hace falta para modificar el código. */
    public function analyzeTheme(): ?array {
        $theme = $this->section('themes')['active_theme'] ?? [];
        if (!is_array($theme) || !$theme) return null;
        $hasUpdate = (bool) ($theme['has_update'] ?? false);
        $isChild = (bool) ($theme['is_child_theme'] ?? false);
        $name = (string) ($theme['name'] ?? '') ?: self::text('theme.unknown');
        $parent = $theme['parent_theme'] ?? null;
        if (is_array($parent)) $parent = $parent['name'] ?? null;
        $vars = [
            'name' => $name, 'version' => $theme['version'] ?? '', 'parent' => $parent ?? '—',
            'childSuffix' => $isChild ? self::text('theme.child_suffix') : '',
        ];
        return $this->metric(
            'theme_active', 'theme', $name, $hasUpdate ? 'update' : ($isChild ? 'child' : 'ok'), $hasUpdate ? 75 : 100, $vars,
            [
                'name' => $name, 'version' => $theme['version'] ?? '', 'author' => $theme['author'] ?? '', 'isChild' => $isChild,
                'parent' => $parent, 'isBlockTheme' => (bool) ($theme['is_block_theme'] ?? false), 'hasUpdate' => $hasUpdate,
            ]
        );
    }

    public function analyzeInactiveThemes(): ?array {
        $themes = $this->section('themes');
        $inactive = array_values(array_filter((array) ($themes['installed'] ?? []), fn($t) => empty($t['is_active'])));
        // El padre del tema activo está en uso aunque figure como inactivo.
        $parent = $themes['active_theme']['parent_theme'] ?? null;
        if (is_array($parent)) $parent = $parent['name'] ?? null;
        $inactive = array_values(array_filter($inactive, fn($t) => $parent === null || !in_array($parent, [$t['name'] ?? '', $t['slug'] ?? ''], true)));
        $count = count($inactive);
        // Conviene dejar uno de WordPress como respaldo.
        if ($count <= 1) return null;
        $list = array_map(fn($t) => ['name' => $t['name'] ?? '?', 'version' => $t['version'] ?? '', 'hasUpdate' => (bool) ($t['has_update'] ?? false)], $inactive);
        $total = (int) ($themes['total_themes'] ?? 0) ?: count((array) $themes['installed']);
        return $this->metric('themes_inactive', 'themesinact', $count, 'found', $count <= 4 ? 82 : 72, ['count' => $count, 'total' => $total], ['count' => $count, 'inactive' => $list]);
    }
}
