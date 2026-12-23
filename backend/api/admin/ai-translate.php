<?php
/**
 * POST /api/admin/ai-translate.php
 *
 * Traduce uno o varios strings con un provider de IA (ChatGPT / Claude /
 * Google Translate) y opcionalmente guarda el resultado en la tabla
 * translations con source='ai'.
 *
 * Body:
 *   {
 *     provider?: 'chatgpt' | 'claude' | 'google',  // si se omite, usa el default de settings
 *     sourceLang: 'en',
 *     targetLang: 'fr',
 *     namespace: 'mobile',
 *     items: [
 *       { key: 'viewport.name', text: 'Meta Viewport', context?: '...' },
 *       ...
 *     ],
 *     persist: true   // si true (default), también escribe los overrides en DB
 *   }
 *
 * Response:
 *   { translations: [ { key, text, translated, ok, error? }, ... ] }
 *
 * El endpoint NO detiene el batch si un item falla — devuelve el error
 * inline para que el admin pueda reintentar solo los fallidos. Cada
 * llamada al provider cuesta dinero o cuota así que no hace retry
 * automático — el admin decide.
 */

require_once __DIR__ . '/../bootstrap.php';
Auth::requireAuth();
// Llamadas a IA (Claude/OpenAI) pueden tardar 1-2 min — liberamos el
// lock de sesión PHP para que el admin no quede bloqueado mientras corre.
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

set_time_limit(120); // traducir 50 items puede tardar 1-2 min

$body = Response::getJsonBody();
$sourceLang = strtolower(substr(trim($body['sourceLang'] ?? ''), 0, 2));
$targetLang = strtolower(substr(trim($body['targetLang'] ?? ''), 0, 2));
$namespace = trim($body['namespace'] ?? '');
$items = $body['items'] ?? [];
$persist = !array_key_exists('persist', $body) || !empty($body['persist']);
$providerRequested = $body['provider'] ?? null;

if (!in_array($targetLang, Translator::supported(), true)) {
    Response::error(Translator::t('admin_api.ai_translate.lang_not_supported'), 400);
}
if ($sourceLang === $targetLang) {
    Response::error(Translator::t('admin_api.ai_translate.lang_same'), 400);
}
if (!is_array($items) || empty($items)) {
    Response::error(Translator::t('admin_api.ai_translate.items_required'), 400);
}
if (empty($namespace)) {
    Response::error(Translator::t('admin_api.ai_translate.namespace_required'), 400);
}
if (!preg_match('/^[a-z_][a-z0-9_]{0,63}$/i', $namespace)) {
    Response::error(Translator::t('admin_api.translations.namespace_invalid'), 400);
}

// Instanciar provider (viene del body o del setting default_ai_provider)
$db = Database::getInstance();
$settingsRows = $db->query(
    "SELECT `key`, value FROM settings WHERE `key` IN ('openai_api_key', 'anthropic_api_key', 'google_translate_api_key', 'default_ai_provider', 'openai_model', 'anthropic_model')"
);
$settings = [];
foreach ($settingsRows as $row) {
    $settings[$row['key']] = $row['value'];
}

$providerId = $providerRequested ?: ($settings['default_ai_provider'] ?? 'claude');
if (!in_array($providerId, ['chatgpt', 'claude', 'google'], true)) {
    Response::error(Translator::t('admin_api.ai_translate.provider_invalid'), 400);
}

try {
    $provider = null;
    if ($providerId === 'chatgpt') {
        $key = $settings['openai_api_key'] ?? '';
        if ($key === '') throw new RuntimeException(Translator::t('admin_api.ai_translate.no_key', ['provider' => 'OpenAI']));
        $provider = new ChatGptProvider($key, $settings['openai_model'] ?? 'gpt-4o-mini');
    } elseif ($providerId === 'claude') {
        $key = $settings['anthropic_api_key'] ?? '';
        if ($key === '') throw new RuntimeException(Translator::t('admin_api.ai_translate.no_key', ['provider' => 'Anthropic']));
        $provider = new ClaudeProvider($key, $settings['anthropic_model'] ?? 'claude-sonnet-4-5');
    } else {
        $key = $settings['google_translate_api_key'] ?? '';
        if ($key === '') throw new RuntimeException(Translator::t('admin_api.ai_translate.no_key', ['provider' => 'Google Translate']));
        $provider = new GoogleTranslateProvider($key);
    }
} catch (Throwable $e) {
    Response::error($e->getMessage(), 400);
}

$results = [];
foreach ($items as $i => $item) {
    $key = trim($item['key'] ?? '');
    $text = (string) ($item['text'] ?? '');
    $context = (string) ($item['context'] ?? '');

    if ($key === '' || $text === '') {
        $results[] = [
            'key' => $key,
            'text' => $text,
            'translated' => null,
            'ok' => false,
            'error' => 'Empty key or text',
        ];
        continue;
    }

    try {
        $translated = $provider->translate($text, $sourceLang, $targetLang, $context);

        if ($persist) {
            $db->upsert(
                'translations',
                [
                    'lang' => $targetLang,
                    'namespace' => $namespace,
                    'key' => $key,
                    'value' => $translated,
                    'source' => 'ai',
                    'ai_provider' => $providerId,
                    'reviewed' => 0,
                    'updated_at' => date('Y-m-d H:i:s'),
                ],
                ['lang', 'namespace', 'key'],
                ['value', 'source', 'ai_provider', 'reviewed', 'updated_at']
            );
        }

        $results[] = [
            'key' => $key,
            'text' => $text,
            'translated' => $translated,
            'ok' => true,
        ];
    } catch (Throwable $e) {
        $results[] = [
            'key' => $key,
            'text' => $text,
            'translated' => null,
            'ok' => false,
            'error' => $e->getMessage(),
        ];
    }
}

if ($persist) {
    Translator::reset();
}

$okCount = count(array_filter($results, fn($r) => $r['ok']));
$errorCount = count($results) - $okCount;

Response::success([
    'provider' => $providerId,
    'providerName' => $provider->getName(),
    'translations' => $results,
    'totalCount' => count($results),
    'okCount' => $okCount,
    'errorCount' => $errorCount,
]);
