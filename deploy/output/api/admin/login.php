<?php
require_once dirname(__DIR__) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

Response::requireJson();
$body = Response::getJsonBody();
$password = is_string($body['password'] ?? null) ? $body['password'] : '';

// ─── Honeypot — campo invisible para humanos, bots lo llenan ────────
if (!empty($body['website']) || !empty($body['phone_number'])) {
    usleep(random_int(500_000, 1_500_000));
    Response::error(Translator::t('admin_auth.login.password_incorrect'), 401);
}

if (empty($password)) {
    Response::error(Translator::t('admin_auth.login.password_required'));
}

$db = Database::getInstance();
$throttle = new LoginThrottle($db, 'login_attempts', RateLimiter::ip());
try {
    $limit = $throttle->begin();
} catch (Throwable $e) {
    // Sin poder contar intentos no se comprueba ninguna contraseña.
    Logger::error('Login: no se pudieron contar los intentos: ' . $e->getMessage());
    Response::error(Translator::t('api.common.internal_error'), 500);
}
if ($limit['wait'] > 0) {
    header("Retry-After: {$limit['wait']}");
    Response::error($limit['blocked']
        ? Translator::t('admin_auth.login.ip_blocked', ['minutes' => LoginThrottle::WINDOW / 60])
        : Translator::t('admin_auth.login.backoff', ['seconds' => $limit['wait']]), 429);
}

// ─── Verificación de password ────────────────────────────────────────
if (!Auth::login($password)) {
    Response::error(Translator::t('admin_auth.login.password_incorrect'), 401);
}

// Password OK. Revisar si 2FA está habilitado — si lo está, NO
// completamos el login aquí. Dejamos la sesión en "pending 2fa" y
// exigimos un segundo request a login-2fa.php.
try {
    $twoFaEnabled = AdminTwoFactor::isEnabled($db);
} catch (Throwable $e) {
    // Ante la duda no se entra: un fallo de la base no puede saltarse el 2FA.
    Auth::logout();
    Logger::error('Login: no se pudo comprobar si hay 2FA: ' . $e->getMessage());
    Response::error(Translator::t('api.common.internal_error'), 500);
}

if ($twoFaEnabled) {
    // Bajar flag de admin_authenticated (Auth::login() lo había subido)
    // y marcar pending. La sesión queda iniciada pero en estado previo.
    $_SESSION['admin_authenticated'] = false;
    $_SESSION['pending_2fa'] = true;
    $_SESSION['pending_2fa_at'] = time();

    // No limpiar login_attempts todavía — si el atacante robó la password
    // pero no tiene 2FA, queremos que siga bajo backoff en el paso 1.
    Response::success([
        'authenticated' => false,
        'needs2fa'      => true,
    ]);
}

// Sin 2FA — login completado en un solo paso (comportamiento original)
try { $throttle->succeed(); } catch (Throwable $e) { /* no crítico */ }
Response::success([
    'authenticated' => true,
    'csrfToken'     => Auth::getCsrfToken(),
]);
