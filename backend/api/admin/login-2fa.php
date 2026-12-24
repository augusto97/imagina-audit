<?php
/**
 * POST /admin/login-2fa.php — Segundo paso del login cuando 2FA está habilitado.
 *
 * Requiere una sesión previa con pending_2fa=true (fijada por login.php
 * tras validar la password correctamente).
 *
 * Body: { code: '123456' }   (acepta TOTP o recovery code)
 *
 * En éxito: completa el login (admin_authenticated=true, regenera id de
 * sesión, devuelve csrfToken). Los intentos se cuentan en la base de datos,
 * por IP y por cuenta (ver AdminTwoFactor); al pasarse se vuelve al paso 1.
 */

require_once dirname(__DIR__) . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

// Sin cookie no hay nada que validar, y abrir una sesión nueva pisaría la que
// tuviera el navegador: es lo que llega cuando lo pide otra web.
if (Auth::hasSession()) Auth::ensureSession();

// ─── Validar estado pending ─────────────────────────────────────────
if (empty($_SESSION['pending_2fa']) || $_SESSION['pending_2fa'] !== true) {
    Response::error(Translator::t('admin_auth.login2fa.no_pending'), 401);
}

$pendingAt = (int) ($_SESSION['pending_2fa_at'] ?? 0);
$maxAgeSec = 180; // 3 minutos para introducir el código
if ($pendingAt === 0 || (time() - $pendingAt) > $maxAgeSec) {
    unset($_SESSION['pending_2fa'], $_SESSION['pending_2fa_at']);
    Response::error(Translator::t('admin_auth.login2fa.session_expired'), 401);
}

// ─── Verificar código ───────────────────────────────────────────────
$body = Response::getJsonBody();
$code = is_scalar($body['code'] ?? null) ? trim((string) $body['code']) : '';

if ($code === '') {
    Response::error(Translator::t('admin_auth.login2fa.code_required'), 400);
}

$db = Database::getInstance();
$ip = RateLimiter::ip();
try {
    $check = AdminTwoFactor::attempt($db, $code, $ip);
} catch (Throwable $e) {
    Logger::error('No se pudo comprobar el código 2FA: ' . $e->getMessage());
    Response::error(Translator::t('api.common.internal_error'), 500);
}

if ($check['wait'] > 0) {
    unset($_SESSION['pending_2fa'], $_SESSION['pending_2fa_at']);
    header("Retry-After: {$check['wait']}");
    Response::error(Translator::t('admin_auth.login2fa.blocked', ['minutes' => (int) ceil($check['wait'] / 60)]), 429);
}
if (!$check['ok']) {
    Response::error(Translator::t('admin_auth.login2fa.invalid_code'), 422);
}

// ─── Éxito — completar login ────────────────────────────────────────
session_regenerate_id(true);
$_SESSION['admin_authenticated'] = true;
$_SESSION['admin_login_time'] = time();
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

unset($_SESSION['pending_2fa'], $_SESSION['pending_2fa_at']);

try {
    (new LoginThrottle($db, 'login_attempts', $ip))->succeed();
    AdminTwoFactor::rememberDevice($db);
} catch (Throwable $e) {
    Logger::warning('login-2fa: ' . $e->getMessage());
}

Response::success([
    'authenticated'  => true,
    'csrfToken'      => $_SESSION['csrf_token'],
    'usedRecovery'   => $check['recovery'],
]);
