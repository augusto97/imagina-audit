<?php
/**
 * Módulo "Análisis Interno (WordPress)": lo que solo se ve desde dentro, a
 * partir del JSON del plugin wp-snapshot (PHP y base de datos reales, plugins
 * inactivos, caches, tareas programadas, roles…).
 *
 * Un check devuelve null cuando el snapshot no trae esa sección: no se muestra
 * "no disponible" ni se supone que algo está mal.
 */

class WpSnapshotAnalyzer {
    public function __construct(private array $snapshot) {}

    public function analyze(): array {
        $env = new WpSnapshotEnvironmentChecker($this->snapshot);
        $ext = new WpSnapshotExtensionsChecker($this->snapshot);
        $db = new WpSnapshotDatabaseChecker($this->snapshot);
        $users = new WpSnapshotUsersChecker($this->snapshot);

        $module = ModuleResult::build('wp_internal', 'database', [
            // Actualizaciones
            $env->analyzeWpVersion(),
            $ext->analyzePluginsOutdated(),
            $ext->analyzeTheme(),
            // Seguridad
            $env->analyzeWpDebug(),
            $env->analyzeSsl(),
            $users->analyzeRoleCounts(),
            $env->analyzeXmlRpc(),
            $env->analyzeFileEditing(),
            $env->analyzeAutoUpdates(),
            $env->analyzeDbPrefix(),
            // Limpieza
            $ext->analyzePluginsInactive(),
            $ext->analyzeInactiveThemes(),
            $ext->analyzePluginOverload(),
            $ext->analyzeAutoUpdatePlugins(),
            $ext->analyzeMuPluginsDropins(),
            // Servidor y rendimiento
            $env->analyzePhp(),
            $env->analyzeDatabase(),
            $env->analyzeOpcache(),
            $env->analyzePageCache(),
            $env->analyzeObjectCache(),
            $env->analyzeUploadLimits(),
            $env->analyzeImageEditor(),
            $env->analyzePermalinks(),
            // Base de datos y contenido
            $db->analyzeAutoload(),
            $db->analyzeCron(),
            $db->analyzeDbEngine(),
            $db->analyzeDbSize(),
            $db->analyzeRevisions(),
            $db->analyzeTransients(),
            $db->analyzeOrphanedMeta(),
            $db->analyzeMedia(),
            $db->analyzePostTypes(),
            $db->analyzeRestApi(),
            $users->analyzeAppPasswords(),
        ]);

        $siteName = (string) ($this->snapshot['site_name'] ?? '');
        if ($module['score'] !== null) {
            $summary = Translator::t('wp_snapshot.summary.prefix', ['score' => $module['score']]);
            foreach ($module['metrics'] as $metric) {
                if ($metric['id'] === 'plugins_outdated' && $metric['value'] > 0) {
                    $summary .= Translator::t('wp_snapshot.summary.outdated', ['outdated' => $metric['value'], 'total' => $metric['details']['total']]);
                }
            }
            if ($siteName !== '') $summary .= Translator::t('wp_snapshot.summary.site', ['name' => $siteName]);
            $module['summary'] = $summary;
        }

        return $module + [
            'snapshotMeta' => [
                'siteName' => $siteName,
                'generatedAt' => $this->snapshot['generated_at'] ?? '',
                'generatorVersion' => $this->snapshot['generator_version'] ?? '',
            ],
        ];
    }
}
