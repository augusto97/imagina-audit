<?php
/**
 * 2FA TOTP admin endpoint.
 *
 * GET  /admin/2fa.php                  → status { enabled, hasRecoveryCodes }
 * POST /admin/2fa.php?action=setup     → { secret, otpauthUri }
 *        genera un secret nuevo y su URI para QR. No lo guarda aún:
 *        el cliente debe pasar el secret + un código correcto al enable.
 * POST /admin/2fa.php?action=enable    → body { secret, code }
 *        valida el código contra el secret, guarda el secret en settings,
 *        genera y devuelve recovery codes (una sola vez).
 * POST /admin/2fa.php?action=disable   → body { password, code }
 *        exige password + TOTP válido o recovery code, luego limpia.
 *
 * Requiere auth admin + CSRF (Auth::requireAuth lo maneja).
 */

require_once dirname(__DIR__) . '/bootstrap.php';
Auth::requireAuth();

$method = $_SERVER['REQUEST_METHOD'];
$db = Database::getInstance();

// ─── Helpers internos ───────────────────────────────────────────────

function twoFaGetSetting(string $key): ?string {
    global $db;
    // Si la base falla, que falle la petición: «no se pudo leer» no es «no está».
    $row = $db->queryOne("SELECT value FROM settings WHERE `key` = ?", [$key]);
    return $row ? (string) $row['value'] : null;
}

function twoFaSetSetting(string $key, string $value): void {
    global $db;
    $db->setting($key, $value);
}

function twoFaDeleteSetting(string $key): void {
    global $db;
    $db->execute("DELETE FROM settings WHERE `key` = ?", [$key]);
}

function twoFaVerifyPassword(string $password): bool {
    $hash = twoFaGetSetting('admin_password_hash') ?? env('ADMIN_PASSWORD_HASH', '');
    if (empty($hash)) return false;
    return password_verify($password, $hash);
}

/**
 * Código de la app o de recuperación, con el mismo límite de intentos que el
 * login: una sesión robada no debe poder probar códigos sin fin.
 */
function twoFaAttempt(string $code, string $error): void {
    global $db;
    $check = AdminTwoFactor::attempt($db, $code, RateLimiter::ip());
    if ($check['wait'] > 0) {
        header("Retry-After: {$check['wait']}");
        Response::error(Translator::t('admin_auth.login2fa.blocked', ['minutes' => (int) ceil($check['wait'] / 60)]), 429);
    }
    if (!$check['ok']) Response::error(Translator::t($error), 401);
}

// ─── GET status ─────────────────────────────────────────────────────

if ($method === 'GET') {
    $enabled = twoFaGetSetting('admin_2fa_enabled') === '1';
    $codes = twoFaGetSetting('admin_2fa_recovery_codes');
    $codesLeft = 0;
    if ($codes) {
        $decoded = json_decode($codes, true);
        if (is_array($decoded)) $codesLeft = count($decoded);
    }

    Response::success([
        'enabled'          => $enabled,
        'recoveryCodesLeft' => $codesLeft,
    ]);
}

// ─── POST actions ───────────────────────────────────────────────────

if ($method !== 'POST') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

$action = $_GET['action'] ?? '';
$body = Response::getJsonBody();

// ─── action=setup ───────────────────────────────────────────────────
// Genera un secret nuevo (no lo guarda). El cliente lo usa para
// mostrar el QR y luego lo pasa a enable junto con un código válido.

if ($action === 'setup') {
    if (twoFaGetSetting('admin_2fa_enabled') === '1') {
        Response::error(Translator::t('admin_auth.2fa.already_enabled_reconfigure'), 409);
    }

    $secret = Totp::generateSecret();
    $defaults = require dirname(__DIR__, 2) . '/config/defaults.php';
    $issuer = $defaults['company_name'] ?? 'Imagina Audit';
    $label = 'admin';

    $uri = Totp::otpauthUri($secret, $label, $issuer);

    Response::success([
        'secret'     => $secret,
        'otpauthUri' => $uri,
        'issuer'     => $issuer,
        'label'      => $label,
    ]);
}

// ─── action=enable ──────────────────────────────────────────────────

if ($action === 'enable') {
    if (twoFaGetSetting('admin_2fa_enabled') === '1') {
        Response::error(Translator::t('admin_auth.2fa.already_enabled'), 409);
    }

    $secret = trim((string) ($body['secret'] ?? ''));
    $code = trim((string) ($body['code'] ?? ''));

    if (empty($secret) || empty($code)) {
        Response::error(Translator::t('admin_auth.2fa.secret_and_code_required'), 400);
    }

    if (!Totp::verify($secret, $code)) {
        Response::error(Translator::t('admin_auth.2fa.invalid_totp'), 401);
    }

    // Generar recovery codes antes de guardar
    $recoveryCodes = Totp::generateRecoveryCodes(8);
    $hashes = array_map([Totp::class, 'hashRecoveryCode'], $recoveryCodes);

    twoFaSetSetting('admin_2fa_secret', $secret);
    twoFaSetSetting('admin_2fa_recovery_codes', json_encode($hashes));
    twoFaSetSetting('admin_2fa_enabled', '1');

    Logger::info('2FA habilitado para admin');

    Response::success([
        'enabled'       => true,
        'recoveryCodes' => $recoveryCodes,   // Se muestra una sola vez
    ]);
}

// ─── action=disable ─────────────────────────────────────────────────

if ($action === 'disable') {
    if (twoFaGetSetting('admin_2fa_enabled') !== '1') {
        Response::success(['enabled' => false]);
    }

    $password = (string) ($body['password'] ?? '');
    $code = trim((string) ($body['code'] ?? ''));

    if (empty($password) || empty($code)) {
        Response::error(Translator::t('admin_auth.2fa.password_and_code_required'), 400);
    }

    if (!twoFaVerifyPassword($password)) {
        Response::error(Translator::t('admin_auth.2fa.password_incorrect'), 401);
    }

    twoFaAttempt($code, 'admin_auth.2fa.invalid_totp_or_recovery');

    twoFaDeleteSetting('admin_2fa_enabled');
    twoFaDeleteSetting('admin_2fa_secret');
    twoFaDeleteSetting('admin_2fa_recovery_codes');

    Logger::info('2FA deshabilitado para admin');

    Response::success(['enabled' => false]);
}

// ─── action=regenerate-recovery ─────────────────────────────────────
// Tira los recovery codes actuales y genera nuevos. Requiere TOTP válido
// para evitar que alguien con cookie de sesión robada los regenere.

if ($action === 'regenerate-recovery') {
    if (twoFaGetSetting('admin_2fa_enabled') !== '1') {
        Response::error(Translator::t('admin_auth.2fa.not_enabled'), 409);
    }
    $code = trim((string) ($body['code'] ?? ''));
    twoFaAttempt($code, 'admin_auth.2fa.invalid_totp_only');

    $recoveryCodes = Totp::generateRecoveryCodes(8);
    $hashes = array_map([Totp::class, 'hashRecoveryCode'], $recoveryCodes);
    twoFaSetSetting('admin_2fa_recovery_codes', json_encode($hashes));

    Response::success(['recoveryCodes' => $recoveryCodes]);
}

Response::error(Translator::t('admin_auth.2fa.unknown_action'), 400);
