<?php
/**
 * POST /api/user/password — el cliente cambia su propia contraseña.
 * Body: { current, password }. Cierra sus demás sesiones y conserva esta.
 */

require_once __DIR__ . '/../bootstrap.php';
UserAuth::requireAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

$body = Response::getJsonBody();
$current = is_string($body['current'] ?? null) ? $body['current'] : '';
$password = is_string($body['password'] ?? null) ? $body['password'] : '';
$user = UserAuth::currentUser();

if (strlen($password) < PasswordReset::MIN_LENGTH) {
    Response::error(Translator::t('user_api.password.too_short', ['min' => PasswordReset::MIN_LENGTH]), 400);
}

try {
    // Con una sesión ajena abierta no se puede adivinar la contraseña a base de intentos.
    if (!RateLimiter::allow('user-password', "user:{$user['id']}", 10, 900)) {
        header('Retry-After: 900');
        Response::error(Translator::t('user_api.password.too_many'), 429);
    }
    if (!UserAuth::changePassword($user['id'], $current, $password)) {
        Response::error(Translator::t('user_api.password.current_wrong'), 400);
    }
    RateLimiter::clear('user-password', "user:{$user['id']}");
} catch (Throwable $e) {
    Logger::error('user/password: ' . $e->getMessage());
    Response::error(Translator::t('api.common.internal_error'), 500);
}

Response::sendAndContinue(['changed' => true, 'csrfToken' => UserAuth::getCsrfToken()]);
PasswordReset::notifyChanged($user['id']);
