<?php
/**
 * Router principal de la API
 * Carga las dependencias y enruta las peticiones
 */

// Configuración base
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Cargar configuración
require_once dirname(__DIR__) . '/config/env.php';

// Autoload de clases
spl_autoload_register(function (string $class) {
    $paths = [
        dirname(__DIR__) . '/lib/' . $class . '.php',
        dirname(__DIR__) . '/lib/db/' . $class . '.php',
        dirname(__DIR__) . '/lib/providers/' . $class . '.php',
        dirname(__DIR__) . '/analyzers/' . $class . '.php',
    ];

    foreach ($paths as $path) {
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

// Inicializar base de datos si no existe
try {
    $db = Database::getInstance();
    $db->initSchema();
} catch (Throwable $e) {
    Logger::error('Error inicializando DB: ' . $e->getMessage());
}

// Actualizador: la versión recién instalada finaliza el cambio y poda
// versiones viejas en su primera petición (solo actúa si hay marcadores).
try { UpdateManager::boot(); } catch (Throwable $e) { /* nunca bloquear la app */ }

// Headers CORS
Response::cors();

// Determinar el endpoint solicitado
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$basePath = '/api/';
$path = parse_url($requestUri, PHP_URL_PATH);

// Remover el prefijo base
if (str_contains($path, $basePath)) {
    $endpoint = substr($path, strpos($path, $basePath) + strlen($basePath));
} else {
    $endpoint = basename($path, '.php');
}

$endpoint = rtrim($endpoint, '/');

// Enrutamiento
switch ($endpoint) {
    case 'audit':
        require __DIR__ . '/audit.php';
        break;

    case 'audit-status':
        require __DIR__ . '/audit-status.php';
        break;

    case 'scan-progress':
        require __DIR__ . '/scan-progress.php';
        break;

    case 'config':
        require __DIR__ . '/config.php';
        break;

    case 'languages':
        require __DIR__ . '/languages.php';
        break;

    case 'frontend-locales':
        require __DIR__ . '/frontend-locales.php';
        break;

    case 'health':
        require __DIR__ . '/health.php';
        break;

    case 'diag':
        require __DIR__ . '/diag.php';
        break;

    case 'setup/status':
        require __DIR__ . '/setup/status.php';
        break;

    case 'setup/test-db':
        require __DIR__ . '/setup/test-db.php';
        break;

    case 'setup/install':
        require __DIR__ . '/setup/install.php';
        break;

    case 'admin/login':
        require __DIR__ . '/admin/login.php';
        break;

    case 'admin/logout':
        require __DIR__ . '/admin/logout.php';
        break;

    case 'admin/session':
        require __DIR__ . '/admin/session.php';
        break;

    case 'admin/dashboard':
        require __DIR__ . '/admin/dashboard.php';
        break;

    case 'admin/leads':
        require __DIR__ . '/admin/leads.php';
        break;

    case 'admin/lead-detail':
        require __DIR__ . '/admin/lead-detail.php';
        break;

    case 'admin/settings':
        require __DIR__ . '/admin/settings.php';
        break;

    case 'admin/vulnerabilities':
        require __DIR__ . '/admin/vulnerabilities.php';
        break;

    case 'admin/checklist':
        require __DIR__ . '/admin/checklist.php';
        break;

    case 'admin/waterfall':
        require __DIR__ . '/admin/waterfall.php';
        break;

    case 'admin/snapshot':
        require __DIR__ . '/admin/snapshot.php';
        break;

    case 'admin/queue-status':
        require __DIR__ . '/admin/queue-status.php';
        break;

    case 'admin/pin-audit':
        require __DIR__ . '/admin/pin-audit.php';
        break;

    case 'admin/retention-preview':
        require __DIR__ . '/admin/retention-preview.php';
        break;

    case 'admin/users':
        require __DIR__ . '/admin/users.php';
        break;

    case 'admin/plans':
        require __DIR__ . '/admin/plans.php';
        break;

    case 'admin/languages':
        require __DIR__ . '/admin/languages.php';
        break;

    case 'admin/scoring':
        require __DIR__ . '/admin/scoring.php';
        break;

    case 'admin/queue-actions':
        require __DIR__ . '/admin/queue-actions.php';
        break;

    case 'admin/diagnostics':
        require __DIR__ . '/admin/diagnostics.php';
        break;
    case 'admin/perf-lab':
        require __DIR__ . '/admin/perf-lab.php';
        break;
    case 'admin/update':
        require __DIR__ . '/admin/update.php';
        break;

    case 'admin/migrate-database':
        require __DIR__ . '/admin/migrate-database.php';
        break;

    case 'admin/backup':
        require __DIR__ . '/admin/backup.php';
        break;

    case 'admin/translations-export':
        require __DIR__ . '/admin/translations-export.php';
        break;

    case 'admin/translations-import':
        require __DIR__ . '/admin/translations-import.php';
        break;

    case 'admin/projects':
        require __DIR__ . '/admin/projects.php';
        break;

    case 'password-forgot':
        require __DIR__ . '/password-forgot.php';
        break;

    case 'password-reset':
        require __DIR__ . '/password-reset.php';
        break;

    case 'user/password':
        require __DIR__ . '/user/password.php';
        break;

    case 'user/login':
        require __DIR__ . '/user/login.php';
        break;

    case 'user/logout':
        require __DIR__ . '/user/logout.php';
        break;

    case 'user/session':
        require __DIR__ . '/user/session.php';
        break;

    case 'user/audits':
        require __DIR__ . '/user/audits.php';
        break;

    case 'user/projects':
        require __DIR__ . '/user/projects.php';
        break;

    case 'user/project-checklist':
        require __DIR__ . '/user/project-checklist.php';
        break;

    case 'user/project-share':
        require __DIR__ . '/user/project-share.php';
        break;

    case 'shared/project':
        require __DIR__ . '/shared/project.php';
        break;

    default:
        // Las que no están en la lista: mismo nombre que su archivo.
        if (preg_match('#^[a-z0-9-]+(?:/[a-z0-9-]+)?$#', $endpoint) && !in_array($endpoint, ['index', 'bootstrap'], true) && is_file(__DIR__ . "/$endpoint.php")) {
            require __DIR__ . "/$endpoint.php";
            break;
        }
        Response::error(Translator::t('api.common.endpoint_not_found'), 404);
}
