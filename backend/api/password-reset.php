<?php
/**
 * POST /api/password-reset — usa un enlace de contraseña olvidada.
 *
 * Body: { token }            → comprueba que el enlace sirve: { email }.
 *       { token, password }  → pone la contraseña nueva: { email, changed }.
 *
 * No abre sesión: después se entra como siempre, con la verificación en dos
 * pasos si está activada.
 */

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

$body = Response::getJsonBody();
$token = $body['token'] ?? null;
$password = $body['password'] ?? null;

try {
    if (!RateLimiter::allow('password-reset', RateLimiter::ip(), 60)) {
        header('Retry-After: 3600');
        Response::error(Translator::t('user_api.password.too_many'), 429);
    }

    $account = PasswordReset::find($token);
    if ($account !== null && $password !== null) {
        if (!is_string($password) || strlen($password) < PasswordReset::MIN_LENGTH) {
            Response::error(Translator::t('user_api.password.too_short', ['min' => PasswordReset::MIN_LENGTH]), 400);
        }
        $account = PasswordReset::complete($token, $password);
    }
    if ($account === null) Response::error(Translator::t('user_api.password.link_invalid'), 410);
} catch (Throwable $e) {
    Logger::error('password-reset: ' . $e->getMessage());
    Response::error(Translator::t('api.common.internal_error'), 500);
}

if ($password === null) Response::success(['email' => $account['email']]);

// Quien olvidó la contraseña suele venir de varios intentos fallidos: que
// ahora pueda entrar sin esperar.
$isAdmin = $account['id'] === null;
try {
    (new LoginThrottle(Database::getInstance(), $isAdmin ? 'login_attempts' : 'user_login_attempts', RateLimiter::ip()))->succeed();
} catch (Throwable $e) { /* no crítico */ }

Response::sendAndContinue(['email' => $account['email'], 'changed' => true]);
PasswordReset::notifyChanged($account['id']);
