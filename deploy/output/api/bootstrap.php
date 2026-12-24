<?php
/**
 * Bootstrap — carga dependencias si se accede al archivo PHP directamente
 * (sin pasar por index.php).
 *
 * Además asegura que las carpetas críticas existen y son escribibles por
 * el proceso PHP. Si el usuario subió los archivos por SFTP sin ajustar
 * permisos, esto los corrige automáticamente (el proceso PHP es el dueño
 * de los archivos subidos por SFTP en la mayoría de hostings).
 */

// Muchas rutas se abren directamente, sin pasar por index.php: un aviso de PHP
// no puede acabar en la respuesta, ni una excepción salir como un 200.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $e) {
        try {
            Logger::error('Sin capturar: ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
            $message = Translator::t('api.common.internal_error');
        } catch (Throwable $ignored) {
            $message = 'Internal error';
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    });
}

if (!function_exists('env')) {
    require_once dirname(__DIR__) . '/config/env.php';
}

if (!class_exists('Database')) {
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
}

// Auto-fix: asegurar que las carpetas escribibles existen con permisos correctos.
// @ suprime warnings si el proceso PHP no es dueño de los archivos —
// el check de /api/diag.php detectará el problema y lo reportará.
(function () {
    $base = dirname(__DIR__);
    foreach (['cache', 'logs', 'database', 'uploads', 'storage', 'storage/plugins'] as $dir) {
        $path = "$base/$dir";
        if (!is_dir($path)) {
            @mkdir($path, 0755, true);
        }
        if (is_dir($path) && !is_writable($path)) {
            @chmod($path, 0755);
        }
    }
    // El actualizador nunca toca estas carpetas: si pierden su .htaccess (una
    // resubida a mano, una limpieza del hosting), se repone aquí.
    foreach (['cache', 'logs', 'storage'] as $dir) ExposureCheck::closeDir("$base/$dir");
    if (is_dir("$base/uploads") && !is_file("$base/uploads/.htaccess")) {
        @file_put_contents("$base/uploads/.htaccess", "# Solo imágenes: nada de aquí se ejecuta.\n"
            . "<FilesMatch \"\\.(php|php\\d|phtml|phar|inc|env|sh|cgi|pl|py|rb|asp|aspx)$\">\n    Require all denied\n</FilesMatch>\n"
            . "<IfModule mod_headers.c>\n    Header set X-Content-Type-Options \"nosniff\"\n</IfModule>\n");
    }
    // El .env y sus copias: 0600 (solo el dueño).
    foreach (array_merge(["$base/.env"], glob("$base/.env.bak-*") ?: []) as $envFile) {
        if (is_file($envFile) && (fileperms($envFile) & 0777) !== 0600) @chmod($envFile, 0600);
    }
})();

// Inicializar DB + migraciones
try {
    $db = Database::getInstance();
    $db->initSchema();
} catch (Throwable $e) {
    // La app sigue para poder explicar qué pasa, pero que quede escrito.
    try { Logger::error('Error inicializando DB: ' . $e->getMessage()); } catch (Throwable $ignored) { /* sin registro */ }
}

// Actualizador: la versión recién instalada finaliza el cambio y poda
// versiones viejas en su primera petición (solo actúa si hay marcadores).
try { UpdateManager::boot(); } catch (Throwable $e) { /* nunca bloquear la app */ }

// CORS
Response::cors();
