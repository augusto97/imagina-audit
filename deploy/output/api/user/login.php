<?php
/**
 * POST /api/user/login — login del usuario (cuenta creada por el admin).
 *
 * Body: { email, password }
 * Responde: { authenticated, csrfToken, user: { id, email, name, plan } }.
 *
 * Backoff progresivo por IP (misma estrategia que admin/login pero sobre
 * user_login_attempts). Tras 15 intentos fallidos en 15 min se bloquea la
 * IP durante ese mismo window.
 */

require_once __DIR__ . '/../bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

Response::requireJson();
$body = Response::getJsonBody();
$email = is_string($body['email'] ?? null) ? strtolower(trim($body['email'])) : '';
$password = is_string($body['password'] ?? null) ? $body['password'] : '';

// Honeypot — los bots llenan campos invisibles para el humano
if (!empty($body['website']) || !empty($body['phone_number'])) {
    usleep(random_int(500_000, 1_500_000));
    Response::error(Translator::t('user_api.login.invalid_credentials'), 401);
}

if ($email === '' || $password === '') {
    Response::error(Translator::t('user_api.login.credentials_required'), 400);
}

$throttle = new LoginThrottle(Database::getInstance(), 'user_login_attempts', RateLimiter::ip(), $email);
try {
    $limit = $throttle->begin();
} catch (Throwable $e) {
    Logger::error('user/login: no se pudieron contar los intentos: ' . $e->getMessage());
    Response::error(Translator::t('api.common.internal_error'), 500);
}
if ($limit['wait'] > 0) {
    header("Retry-After: {$limit['wait']}");
    Response::error($limit['blocked']
        ? Translator::t('user_api.login.ip_blocked', ['minutes' => LoginThrottle::WINDOW / 60])
        : Translator::t('user_api.login.backoff', ['seconds' => $limit['wait']]), 429);
}

// "Cuenta desactivada" solo se dice a quien acertó la contraseña: decirlo
// antes revelaba qué correos tienen cuenta.
$user = UserAuth::login($email, $password, $disabled);
if (!$user) {
    if ($disabled) Response::error(Translator::t('user_api.login.account_disabled'), 403);
    Response::error(Translator::t('user_api.login.invalid_credentials'), 401);
}

try { $throttle->succeed(); } catch (Throwable $e) { /* no crítico */ }

// Devolver user + plan completo
$current = UserAuth::currentUser();
Response::success([
    'authenticated' => true,
    'csrfToken' => UserAuth::getCsrfToken(),
    'user' => $current,
    'quota' => $current && $current['plan']
        ? UserAuth::quota($current['id'], (int) $current['plan']['monthlyLimit'])
        : null,
]);
