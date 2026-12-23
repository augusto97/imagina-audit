<?php
/**
 * /admin/guides.php — editar las guías de solución del informe técnico.
 *
 * GET     ?lang=es                    → todas, con el nombre de cada comprobación
 * PUT     body { id, lang, body }     → guardar una versión propia (vacía = no mostrarla)
 * DELETE  ?id=spf&lang=es             → volver a la original
 */
require_once dirname(__DIR__) . '/bootstrap.php';
Auth::requireAuth();
session_write_close();

$method = $_SERVER['REQUEST_METHOD'];
$body = $method === 'PUT' ? Response::getJsonBody() : [];
$lang = (string) ($body['lang'] ?? $_GET['lang'] ?? Translator::getLang());
if (!in_array($lang, Translator::supported(), true)) Response::error(Translator::t('admin_api.guides.unknown'), 404);
$id = (string) ($body['id'] ?? $_GET['id'] ?? '');

if ($method === 'PUT') {
    if (mb_strlen((string) ($body['body'] ?? '')) > Guides::MAX_LENGTH) {
        Response::error(Translator::t('admin_api.guides.too_long', ['max' => Guides::MAX_LENGTH]));
    }
    if (!Guides::save($id, $lang, (string) ($body['body'] ?? ''))) Response::error(Translator::t('admin_api.guides.unknown'), 404);
} elseif ($method === 'DELETE') {
    Guides::reset($id, $lang);
} elseif ($method !== 'GET') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

// Los nombres van en el idioma de la pantalla, no en el de la guía que se edita.
$areas = [];
foreach (MetricCatalog::all() as $module => $info) {
    foreach ($info['metrics'] as $metric) $areas[$metric['id']] ??= ['module' => $module, 'area' => $info['name'], 'name' => $metric['name']];
}
Response::success(['lang' => $lang, 'guides' => array_values(array_map(fn(array $g) => $g + [
    'module' => $areas[$g['id']]['module'], 'area' => $areas[$g['id']]['area'],
    'names' => array_values(array_unique(array_map(fn($m) => $areas[$m]['name'], $g['metrics']))),
], Guides::all($lang)))]);
