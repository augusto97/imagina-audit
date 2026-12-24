<?php
/**
 * Autenticación y sesión de usuarios (cuentas creadas por el admin).
 *
 * Separada de Auth (admin) para que las dos sesiones puedan coexistir —
 * el admin mantiene `admin_authenticated`, el usuario `user_authenticated`
 * + `user_id`. Comparten el mismo PHPSESSID pero no se pisan.
 *
 * El flujo de login está protegido por:
 *   - Backoff progresivo por IP (0s → 2s → 5s → 15s → 60s → 5min).
 *   - Límite duro: 15 intentos fallidos en 15 min → IP bloqueada.
 *   - Cuenta deshabilitada (`is_active=0`) bloquea login aunque la
 *     password sea correcta.
 */

class UserAuth {
    /** Hash con el mismo coste que los de las cuentas; no corresponde a ninguna. */
    private const DUMMY_HASH = '$2y$10$9a5NfcJGB1ACtmMCKv59DuhklW5ljv/dR6wSHlFEiJp80Ra6Ikuy.';

    /** Comparte la sesión (y los flags de su cookie) con el admin. */
    private static function ensureSession(): void {
        Auth::ensureSession();
    }

    /**
     * Valida credenciales y abre sesión. Devuelve el user array en éxito o
     * null si fallan credenciales / cuenta deshabilitada.
     *
     * @param ?bool $disabled true si la contraseña era correcta pero la cuenta
     *                        está desactivada.
     */
    public static function login(string $email, string $password, ?bool &$disabled = null): ?array {
        $disabled = false;
        $email = strtolower(trim($email));
        if ($email === '' || $password === '') return null;

        try {
            $db = Database::getInstance();
            $row = $db->queryOne(
                "SELECT id, email, password_hash, name, plan_id, is_active FROM users WHERE email = ?",
                [$email]
            );
            // Sin cuenta se comprueba igualmente contra un hash cualquiera: si
            // no, la respuesta más rápida delata que el correo no existe.
            $hash = $row ? (string) $row['password_hash'] : self::DUMMY_HASH;
            if (!password_verify($password, $hash) || !$row) return null;
            if ((int) ($row['is_active'] ?? 0) !== 1) {
                $disabled = true;
                return null;
            }

            self::ensureSession();
            session_regenerate_id(true);
            $_SESSION['user_authenticated'] = true;
            $_SESSION['user_id'] = (int) $row['id'];
            $_SESSION['user_login_time'] = time();
            $_SESSION['user_pwd'] = Auth::fingerprint($hash);
            $_SESSION['user_csrf_token'] = bin2hex(random_bytes(32));

            try {
                $now = $db->now();
                $db->execute("UPDATE users SET last_login_at = $now WHERE id = ?", [$row['id']]);
            } catch (Throwable $e) { /* no crítico */ }

            return [
                'id' => (int) $row['id'],
                'email' => $row['email'],
                'name' => $row['name'],
                'planId' => $row['plan_id'] !== null ? (int) $row['plan_id'] : null,
            ];
        } catch (Throwable $e) {
            Logger::error('UserAuth::login falló: ' . $e->getMessage());
            return null;
        }
    }

    /** Token CSRF específico del user (no se mezcla con el del admin). */
    public static function getCsrfToken(): string {
        self::ensureSession();
        if (empty($_SESSION['user_csrf_token'])) {
            $_SESSION['user_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['user_csrf_token'];
    }

    public static function verifyCsrf(): void {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['POST', 'PUT', 'DELETE', 'PATCH'], true)) return;

        self::ensureSession();
        $sessionToken = $_SESSION['user_csrf_token'] ?? '';
        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

        if (empty($sessionToken) || empty($headerToken) || !hash_equals($sessionToken, $headerToken)) {
            Response::error(Translator::t('user_api.csrf_invalid'), 403, ['code' => 'csrf']);
        }
    }

    /**
     * ¿Hay un user logged-in y la sesión no expiró (30 días)?
     * Las sesiones de user viven más que las de admin porque es un
     * producto self-service — forzar relogin cada 8h sería molesto.
     */
    public static function checkAuth(): bool {
        if (!Auth::hasSession()) return false;
        self::ensureSession();
        if (empty($_SESSION['user_authenticated']) || $_SESSION['user_authenticated'] !== true) {
            return false;
        }
        $loginTime = $_SESSION['user_login_time'] ?? 0;
        if (time() - $loginTime > 30 * 24 * 3600) {
            self::logout();
            return false;
        }
        return true;
    }

    public static function requireAuth(): void {
        // currentUser() y no solo la sesión: una cuenta desactivada o borrada
        // sigue teniendo la suya hasta que se comprueba en la base.
        if (self::currentUser() === null) {
            Response::error(Translator::t('user_api.not_authenticated'), 401);
        }
        self::verifyCsrf();
    }

    /**
     * Devuelve el user activo con su plan (JOIN), o null si no hay sesión.
     * Se consulta la DB en cada llamada para que los cambios del admin
     * (deshabilitar cuenta, cambiar plan) surtan efecto en el próximo request.
     */
    public static function currentUser(): ?array {
        if (!self::checkAuth()) return null;
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if ($userId === 0) return null;

        try {
            $db = Database::getInstance();
            $row = $db->queryOne(
                "SELECT u.id, u.email, u.name, u.plan_id, u.is_active, u.password_hash,
                        p.name AS plan_name, p.monthly_limit AS plan_limit,
                        p.max_projects AS plan_max_projects, p.description AS plan_description
                 FROM users u
                 LEFT JOIN plans p ON p.id = u.plan_id
                 WHERE u.id = ?",
                [$userId]
            );
            if (!$row) {
                self::logout();
                return null;
            }
            // Cuenta desactivada, o contraseña cambiada desde que se abrió la sesión.
            $current = Auth::fingerprint((string) $row['password_hash']);
            $_SESSION['user_pwd'] ??= $current;
            if ((int) ($row['is_active'] ?? 0) !== 1 || !hash_equals($_SESSION['user_pwd'], $current)) {
                self::logout();
                return null;
            }
            return [
                'id' => (int) $row['id'],
                'email' => $row['email'],
                'name' => $row['name'],
                'plan' => $row['plan_id'] !== null ? [
                    'id' => (int) $row['plan_id'],
                    'name' => $row['plan_name'],
                    'monthlyLimit' => (int) ($row['plan_limit'] ?? 0),
                    'maxProjects' => (int) ($row['plan_max_projects'] ?? 0),
                    'description' => $row['plan_description'],
                ] : null,
            ];
        } catch (Throwable $e) {
            Logger::error('UserAuth::currentUser falló: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Cantidad de audits que este user lanzó en el mes calendario vigente
     * (desde el día 1 a las 00:00). Los audits con user_id=NULL (scans
     * públicos) no cuentan, y tampoco los informes servidos desde la caché.
     */
    public static function currentMonthAuditCount(int $userId): int {
        $db = Database::getInstance();
        return (int) $db->scalar(
            "SELECT COUNT(*) FROM audits WHERE user_id = ? AND source_audit_id IS NULL AND created_at >= ?",
            [$userId, $db->startOfMonth()]
        );
    }

    /** Análisis a la vez por cuenta: que una sola no ocupe la cola de todos. */
    public const MAX_PENDING = 5;

    /** Análisis de este user que esperan turno o están en marcha. */
    public static function pendingAuditCount(int $userId): int {
        $rows = Database::getInstance()->query("SELECT lead_data_json FROM audit_jobs WHERE status IN ('queued', 'running')");
        return count(array_filter($rows, fn($r) => (int) (json_decode((string) $r['lead_data_json'], true)['userId'] ?? 0) === $userId));
    }

    /**
     * Cuota del user: {used, limit, remaining, unlimited}. Los que están en la
     * cola también cuentan: si no, lanzándolos de golpe se saltaba el límite.
     * limit=0 se interpreta como "ilimitado" (flag explícito para el admin).
     */
    public static function quota(int $userId, int $monthlyLimit): array {
        $used = self::currentMonthAuditCount($userId) + self::pendingAuditCount($userId);
        $unlimited = $monthlyLimit === 0;
        return [
            'used' => $used,
            'limit' => $monthlyLimit,
            'remaining' => $unlimited ? null : max(0, $monthlyLimit - $used),
            'unlimited' => $unlimited,
        ];
    }

    /**
     * Cambia la contraseña de la cuenta con la sesión abierta. Las demás
     * sesiones se cierran solas porque guardan el resumen de la anterior.
     */
    public static function changePassword(int $userId, string $current, string $new): bool {
        $db = Database::getInstance();
        $hash = (string) $db->scalar('SELECT password_hash FROM users WHERE id = ?', [$userId]);
        if ($hash === '' || !password_verify($current, $hash)) return false;
        $newHash = password_hash($new, PASSWORD_BCRYPT);
        $db->execute('UPDATE users SET password_hash = ? WHERE id = ?', [$newHash, $userId]);
        self::ensureSession();
        $_SESSION['user_pwd'] = Auth::fingerprint($newHash);
        return true;
    }

    /**
     * Borra la cuenta. Sus análisis se quedan (son del historial del admin)
     * pero marcados como privados: sin dueño parecerían de un visitante, y
     * esos los puede ver cualquiera.
     */
    public static function deleteAccount(Database $db, int $userId): void {
        $db->transaction(function () use ($db, $userId) {
            $db->execute('UPDATE audits SET user_id = NULL, was_private = 1 WHERE user_id = ?', [$userId]);
            $db->execute('DELETE FROM users WHERE id = ?', [$userId]);
        });
    }

    /** Cierra solo la sesión de user (deja intacta la de admin). */
    public static function logout(): void {
        self::ensureSession();
        unset(
            $_SESSION['user_authenticated'],
            $_SESSION['user_id'],
            $_SESSION['user_login_time'],
            $_SESSION['user_pwd'],
            $_SESSION['user_csrf_token']
        );
    }
}
