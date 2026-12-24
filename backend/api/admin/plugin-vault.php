<?php
/**
 * GET /api/admin/plugin-vault.php
 *   Devuelve estado de los plugins gestionados (versión, última verificación,
 *   tamaño, URL pública de descarga).
 *
 * POST /api/admin/plugin-vault.php
 *   Body: { slug: 'wp-snapshot', force?: true, approved?: publishedAt de la versión que se vio }
 *   Mira en GitHub si hay versión nueva. Con force=true la descarga y es la que
 *   reciben los clientes desde ese momento.
 */
require_once dirname(__DIR__) . '/bootstrap.php';
Auth::requireAuth();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $catalog = PluginVault::catalog();
    $items = [];
    foreach ($catalog as $slug => $_) {
        $items[] = PluginVault::status($slug);
    }
    Response::success(['plugins' => $items]);
}

if ($method === 'POST') {
    // Refresco bajo demanda. La descarga real puede tardar varios segundos
    // (clone del ZIP de GitHub + recompresión), así que damos margen.
    set_time_limit(120);

    $body = Response::getJsonBody();
    $slug = (string) ($body['slug'] ?? '');
    $force = (bool) ($body['force'] ?? false);

    if (!isset(PluginVault::catalog()[$slug])) {
        Response::error(Translator::t('admin_api.plugin_vault.unknown_plugin'), 400);
    }

    $approved = is_string($body['approved'] ?? null) ? $body['approved'] : null;
    $status = $force ? PluginVault::refresh($slug, true, $approved) : PluginVault::check($slug);
    if ($status === null) {
        Response::error(Translator::t('admin_api.plugin_vault.github_error'), 500);
    }
    Response::success(['plugin' => $status]);
}

Response::error(Translator::t('api.common.method_not_allowed'), 405);
