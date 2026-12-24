<?php
/**
 * Contraseña olvidada: enlace por correo para poner una nueva, tanto en las
 * cuentas de cliente como en el panel.
 *
 *   - El enlace lleva 256 bits al azar y en la base solo queda su resumen.
 *   - Sirve una vez, caduca, y deja de valer si entretanto cambian la
 *     contraseña o el correo de la cuenta.
 *   - Cambiar la contraseña cierra las demás sesiones (ver Auth::fingerprint)
 *     y no salta la verificación en dos pasos: después hay que entrar.
 */
final class PasswordReset {

    /** Da tiempo a los primeros reintentos de la bandeja de salida (1, 11 y 71 min). */
    public const VALID_SECONDS = 7200;
    public const MIN_LENGTH = 10;

    /** ¿Puede la app enviar enlaces? No depende de ninguna cuenta. */
    public static function canSend(): bool {
        return ReportSummary::link('') !== null
            && ((string) ReportSummary::setting('smtp_host', '') !== '' || function_exists('mail'));
    }

    /** Correo que recibe el enlace del panel. Se ve y se cambia en Ajustes generales. */
    public static function adminEmail(): string {
        $email = trim((string) ReportSummary::setting('admin_email', ''));
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    /**
     * Crea el enlace y lo envía. No dice si la cuenta existe: quien llama debe
     * haber respondido ya, para que tampoco lo delate el tiempo de respuesta.
     *
     * @param ?string $email null = panel de administración.
     */
    public static function send(?string $email): void {
        try {
            $db = Database::getInstance();
            $id = null;
            if ($email !== null) {
                $id = $db->scalar('SELECT id FROM users WHERE email = ?', [strtolower(trim($email))]);
                if (!$id) return;
            }
            $account = self::account($id === null ? null : (int) $id);
            if ($account === null) return;

            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + self::VALID_SECONDS);
            $db->execute(
                'INSERT INTO password_resets (user_id, token_hash, mark, expires_at, created_at) VALUES (?, ?, ?, ?, ?)',
                [$account['id'], hash('sha256', $token), $account['mark'], $expires, date('Y-m-d H:i:s')]
            );
            // Tras "#": esa parte de la dirección no llega a los registros del
            // servidor ni a otros sitios.
            $page = $account['id'] === null ? 'admin/reset-password' : 'reset-password';
            self::mail($account, 'password_reset', ['link' => ReportSummary::link("$page#$token"), 'hours' => intdiv(self::VALID_SECONDS, 3600)], $expires);
            Outbox::flush(10);
        } catch (Throwable $e) {
            Logger::error('PasswordReset::send: ' . $e->getMessage());
        }
    }

    /** @return ?array{id:?int, email:string, name:string, mark:string, reset:int} null si el enlace ya no sirve. */
    public static function find(mixed $token): ?array {
        if (!is_string($token) || !preg_match('/^[0-9a-f]{64}$/', $token)) return null;
        $row = Database::getInstance()->queryOne(
            'SELECT id, user_id, mark FROM password_resets WHERE token_hash = ? AND expires_at > ?',
            [hash('sha256', $token), date('Y-m-d H:i:s')]
        );
        if (!$row) return null;
        $account = self::account($row['user_id'] === null ? null : (int) $row['user_id']);
        return $account !== null && hash_equals((string) $row['mark'], $account['mark'])
            ? $account + ['reset' => (int) $row['id']]
            : null;
    }

    /** Pone la contraseña nueva y gasta el enlace. Devuelve la cuenta, o null si el enlace no sirve. */
    public static function complete(mixed $token, string $password): ?array {
        $account = self::find($token);
        if ($account === null) return null;

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $db = Database::getInstance();
        $done = $db->transaction(function () use ($db, $account, $hash): bool {
            // Con dos peticiones a la vez, solo una consigue borrarlo.
            if ($db->execute('DELETE FROM password_resets WHERE id = ?', [$account['reset']]) !== 1) return false;
            if ($account['id'] === null) {
                $db->execute('DELETE FROM password_resets WHERE user_id IS NULL');
                $db->setting('admin_password_hash', $hash);
            } else {
                $db->execute('DELETE FROM password_resets WHERE user_id = ?', [$account['id']]);
                $db->execute('UPDATE users SET password_hash = ? WHERE id = ?', [$hash, $account['id']]);
            }
            return true;
        });
        if (!$done) return null;
        Logger::info('Contraseña cambiada con un enlace: ' . ($account['id'] === null ? 'panel' : "cuenta {$account['id']}"));
        return $account;
    }

    /** Avisa al dueño: si no fue él, tiene que enterarse. */
    public static function notifyChanged(?int $userId): void {
        try {
            $account = self::account($userId);
            if ($account === null) return;
            self::mail($account, 'password_changed', ['date' => gmdate('Y-m-d H:i') . ' UTC']);
            Outbox::flush(10);
        } catch (Throwable $e) {
            Logger::warning('PasswordReset::notifyChanged: ' . $e->getMessage());
        }
    }

    public static function prune(): int {
        return Database::getInstance()->execute('DELETE FROM password_resets WHERE expires_at < ?', [date('Y-m-d H:i:s')]);
    }

    /** Cuenta que puede recibir un enlace; null si no existe, está desactivada o no tiene correo. */
    private static function account(?int $id): ?array {
        if ($id === null) {
            $email = self::adminEmail();
            return $email === '' ? null : ['id' => null, 'email' => $email, 'name' => '', 'mark' => self::mark($email, Auth::passwordHash())];
        }
        $row = Database::getInstance()->queryOne('SELECT email, name, password_hash, is_active FROM users WHERE id = ?', [$id]);
        if (!$row || (int) $row['is_active'] !== 1) return null;
        return ['id' => $id, 'email' => (string) $row['email'], 'name' => trim((string) $row['name']), 'mark' => self::mark((string) $row['email'], (string) $row['password_hash'])];
    }

    private static function mark(string $email, string $hash): string {
        return hash('sha256', "reset|$email|$hash");
    }

    private static function mail(array $account, string $template, array $vars, ?string $expiresAt = null): void {
        $vars += [
            'greeting' => $account['name'] === '' ? Translator::t('email.prospect.hello') : Translator::t('email.prospect.hello_name', ['name' => $account['name']]),
            'what' => Translator::t($account['id'] === null ? 'email.password.panel' : 'email.password.account', ['company' => ReportSummary::companyName()]),
            'company' => ReportSummary::companyName(),
        ];
        Outbox::email($account['email'], Translator::t("email.$template.subject", $vars), LeadNotifier::tidy(Translator::t("email.$template.body", $vars)), null, $expiresAt);
    }
}
