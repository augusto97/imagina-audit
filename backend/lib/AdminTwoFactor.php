<?php
/**
 * Comprobación del segundo paso del admin, con límite de intentos guardado en
 * la base de datos: un contador en la sesión se reinicia pidiendo otra.
 *
 * Dos límites a la vez:
 *
 *   - Por IP: 5 fallos cada 15 minutos.
 *   - Por cuenta: 20 fallos por hora entre todas las IP, contra quien reparte
 *     los intentos entre muchas direcciones.
 *
 * El segundo podría usarse para dejar fuera al dueño, así que no afecta a los
 * códigos de recuperación (no se adivinan) ni a los navegadores que ya entraron
 * antes con el segundo paso: esos llevan una cookie firmada y su propio contador.
 */
final class AdminTwoFactor {

    private const IP_MAX = 5;
    private const IP_WINDOW = 900;
    private const ACCOUNT_MAX = 20;
    private const ACCOUNT_WINDOW = 3600;
    private const COOKIE = 'ia_admin_device';
    private const COOKIE_DAYS = 90;

    public static function isEnabled(Database $db): bool {
        return (string) self::setting($db, 'admin_2fa_enabled') === '1';
    }

    /**
     * Comprueba un código (de la app o de recuperación).
     *
     * @return array{ok:bool, recovery:bool, wait:int} wait > 0: demasiados
     *         intentos; segundos hasta poder repetir.
     */
    public static function attempt(Database $db, string $code, string $ip): array {
        $fail = fn(int $wait = 0) => ['ok' => false, 'recovery' => false, 'wait' => $wait];

        if (!RateLimiter::allow('admin-2fa', $ip, self::IP_MAX, self::IP_WINDOW)) return $fail(self::IP_WINDOW);

        if (self::consumeRecoveryCode($db, $code)) {
            RateLimiter::clear('admin-2fa', $ip);
            return ['ok' => true, 'recovery' => true, 'wait' => 0];
        }

        $device = self::deviceId($db, $_COOKIE[self::COOKIE] ?? null);
        $scope = $device !== null ? "device:$device" : 'admin';
        if (!RateLimiter::allow('admin-2fa-account', $scope, self::ACCOUNT_MAX, self::ACCOUNT_WINDOW, $mark)) {
            self::alert($db);
            return $fail(self::ACCOUNT_WINDOW);
        }

        $secret = (string) self::setting($db, 'admin_2fa_secret');
        if ($secret === '' || !Totp::verify($secret, $code)) return $fail();

        RateLimiter::clear('admin-2fa', $ip);
        RateLimiter::forget($scope, $mark);
        return ['ok' => true, 'recovery' => false, 'wait' => 0];
    }

    /** Recuerda este navegador como uno en el que el admin ya entró. */
    public static function rememberDevice(Database $db): void {
        $expires = time() + self::COOKIE_DAYS * 86400;
        $id = bin2hex(random_bytes(12));
        setcookie(self::COOKIE, "$expires.$id." . self::sign($db, "$expires.$id"), [
            'expires' => $expires,
            'path' => '/',
            'secure' => Auth::isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    /** Gasta un código de recuperación. Con dos peticiones a la vez solo vale una. */
    public static function consumeRecoveryCode(Database $db, string $code): bool {
        $stored = (string) self::setting($db, 'admin_2fa_recovery_codes');
        $hashes = json_decode($stored, true);
        if (!is_array($hashes) || $hashes === []) return false;

        $idx = array_search(Totp::hashRecoveryCode($code), $hashes, true);
        if ($idx === false) return false;
        array_splice($hashes, (int) $idx, 1);

        $used = $db->execute(
            "UPDATE settings SET value = ? WHERE `key` = 'admin_2fa_recovery_codes' AND value = ?",
            [json_encode($hashes), $stored]
        );
        if ($used > 0) Logger::info('Código de recuperación 2FA usado (quedan ' . count($hashes) . ')');
        return $used > 0;
    }

    private static function deviceId(Database $db, mixed $cookie): ?string {
        if (!is_string($cookie) || !preg_match('/^(\d{10})\.([0-9a-f]{24})\.([0-9a-f]{64})$/', $cookie, $m)) return null;
        if ((int) $m[1] < time()) return null;
        return hash_equals(self::sign($db, "$m[1].$m[2]"), $m[3]) ? $m[2] : null;
    }

    /** Cambiar la contraseña o el 2FA invalida todos los navegadores recordados. */
    private static function sign(Database $db, string $data): string {
        $hash = (string) self::setting($db, 'admin_password_hash') ?: (string) env('ADMIN_PASSWORD_HASH', '');
        return hash_hmac('sha256', "device|$data", hash('sha256', $hash . '|' . self::setting($db, 'admin_2fa_secret')));
    }

    /** Quien llega aquí ya acertó la contraseña: el dueño debe saberlo. */
    private static function alert(Database $db): void {
        Logger::warning('2FA: demasiados códigos incorrectos con la contraseña correcta.');
        try {
            $to = (string) self::setting($db, 'lead_notification_email');
            if (!LeadCapture::validEmail($to) || !RateLimiter::allow('admin-2fa-alert', 'admin', 1)) return;
            Mailer::send($to, Translator::t('email.two_factor_alert.subject'), Translator::t('email.two_factor_alert.body'));
        } catch (Throwable $e) {
            Logger::warning('No se pudo avisar de los intentos de 2FA: ' . $e->getMessage());
        }
    }

    private static function setting(Database $db, string $key): mixed {
        return $db->scalar("SELECT value FROM settings WHERE `key` = ?", [$key]);
    }
}
