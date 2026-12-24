<?php
/**
 * POST /api/password-forgot — pide un enlace para cambiar la contraseña.
 *
 * Body: { email } para una cuenta de cliente, { admin: true } para el panel.
 *
 * Responde lo mismo exista o no la cuenta, y antes de mirarlo: ni el texto ni
 * el tiempo de respuesta revelan qué correos están registrados.
 */

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

$body = Response::getJsonBody();
$admin = ($body['admin'] ?? false) === true;
$email = !$admin && is_string($body['email'] ?? null) ? strtolower(trim($body['email'])) : '';
$answer = ['sent' => true, 'hours' => intdiv(PasswordReset::VALID_SECONDS, 3600)];

// Campo trampa: los bots lo rellenan.
if (!empty($body['website'])) Response::success($answer);

if (!$admin && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    Response::error(Translator::t('user_api.password.email_invalid'), 400);
}

try {
    if (!PasswordReset::canSend()) {
        Response::error(Translator::t($admin ? 'user_api.password.no_mail_admin' : 'user_api.password.no_mail'), 503);
    }
    if ($admin && PasswordReset::adminEmail() === '') {
        Response::error(Translator::t('user_api.password.no_admin_email'), 409);
    }
    // El segundo límite cuenta igual para cuentas que no existen.
    if (!RateLimiter::allow('password-forgot', RateLimiter::ip(), 10)
        || !RateLimiter::allow('password-forgot-to', $admin ? 'admin' : "mail:$email", 3)) {
        header('Retry-After: 3600');
        Response::error(Translator::t('user_api.password.too_many_links'), 429);
    }
} catch (Throwable $e) {
    Logger::error('password-forgot: ' . $e->getMessage());
    Response::error(Translator::t('api.common.internal_error'), 500);
}

Response::sendAndContinue($answer);
PasswordReset::send($admin ? null : $email);
