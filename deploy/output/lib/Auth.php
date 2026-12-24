<?php
/**
 * Autenticación y sesión admin
 * Sesión PHP estándar con expiración de 8 horas
 */

class Auth {
    /**
     * Inicia la sesión PHP si no está activa, con cookies endurecidas.
     * Debe llamarse antes de cualquier header/output para que los flags apliquen.
     *
     * Es el ÚNICO sitio que abre sesiones (admin, usuarios y paso 2FA): un
     * session_start() suelto crea la cookie sin HttpOnly, Secure ni SameSite.
     */
    public static function ensureSession(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => self::isHttps(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);

            session_start();
        }
    }

    public static function isHttps(): bool {
        return (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    /**
     * ¿El navegador trae una sesión? Permite consultar "¿es el admin?" en rutas
     * públicas sin crearle una sesión a cada visitante anónimo.
     */
    public static function hasSession(): bool {
        return session_status() === PHP_SESSION_ACTIVE || !empty($_COOKIE[session_name()]);
    }

    /** Hash de la contraseña del admin: el de la base manda sobre el de .env. */
    public static function passwordHash(): string {
        $hash = Database::getInstance()->scalar("SELECT value FROM settings WHERE `key` = 'admin_password_hash'");
        return (string) $hash ?: (string) env('ADMIN_PASSWORD_HASH', '');
    }

    /** Resumen del hash que se guarda en la sesión: si la contraseña cambia, deja de coincidir. */
    public static function fingerprint(string $hash): string {
        return substr(hash('sha256', "session|$hash"), 0, 32);
    }

    /**
     * ¿Sigue puesta la contraseña que traían las primeras versiones? Está en el
     * historial público del código. Se mira una vez por sesión y contraseña.
     */
    public static function usesPublishedPassword(): bool {
        self::ensureSession();
        $hash = self::passwordHash();
        $key = self::fingerprint($hash);
        if (($_SESSION['published_pwd'][0] ?? '') !== $key) {
            $_SESSION['published_pwd'] = [$key, $hash !== '' && password_verify('imagina2024', $hash)];
        }
        return $_SESSION['published_pwd'][1];
    }

    /** Tras cambiar la contraseña: se cierran las demás sesiones y sigue esta. */
    public static function keepSession(): void {
        self::ensureSession();
        $_SESSION['admin_pwd'] = self::fingerprint(self::passwordHash());
    }

    /**
     * Intenta autenticar con una contraseña
     */
    public static function login(string $password): bool {
        try {
            $hash = self::passwordHash();
        } catch (Throwable $e) {
            Logger::error('Error al obtener hash de admin desde DB: ' . $e->getMessage());
            $hash = (string) env('ADMIN_PASSWORD_HASH', '');
        }

        if ($hash === '') {
            Logger::error('No hay contraseña de admin configurada');
            return false;
        }

        if (password_verify($password, $hash)) {
            self::ensureSession();
            session_regenerate_id(true);
            $_SESSION['admin_authenticated'] = true;
            $_SESSION['admin_login_time'] = time();
            $_SESSION['admin_pwd'] = self::fingerprint($hash);
            // Generar token CSRF nuevo en cada login
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            return true;
        }

        return false;
    }

    /**
     * Retorna el token CSRF de la sesión actual. Genera uno si no existe.
     */
    public static function getCsrfToken(): string {
        self::ensureSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Verifica el token CSRF en métodos que modifican estado (POST/PUT/DELETE/PATCH).
     * Responde 403 si no coincide. GET/HEAD/OPTIONS no se verifican.
     */
    public static function verifyCsrf(): void {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['POST', 'PUT', 'DELETE', 'PATCH'], true)) {
            return;
        }

        self::ensureSession();
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

        if (empty($sessionToken) || empty($headerToken) || !hash_equals($sessionToken, $headerToken)) {
            Response::error(Translator::t('api.common.csrf'), 403, ['code' => 'csrf']);
        }
    }

    /**
     * Verifica si el admin está autenticado y la sesión no expiró (8 horas)
     */
    public static function checkAuth(): bool {
        if (!self::hasSession()) return false;
        self::ensureSession();

        if (!isset($_SESSION['admin_authenticated']) || $_SESSION['admin_authenticated'] !== true) {
            return false;
        }

        // Verificar expiración de 8 horas
        $loginTime = $_SESSION['admin_login_time'] ?? 0;
        if (time() - $loginTime > 8 * 3600) {
            self::logout();
            return false;
        }

        // Al cambiar la contraseña, las sesiones que ya estaban abiertas se cierran.
        try {
            $current = self::fingerprint(self::passwordHash());
            // Las de una versión anterior no traen el resumen: se les pone ahora.
            $_SESSION['admin_pwd'] ??= $current;
            if (!hash_equals($_SESSION['admin_pwd'], $current)) {
                self::logout();
                return false;
            }
        } catch (Throwable $e) {
            Logger::warning('No se pudo comprobar la sesión: ' . $e->getMessage());
        }

        return true;
    }

    /**
     * Requiere autenticación o responde con error 401.
     * También verifica CSRF en métodos que modifican estado.
     */
    public static function requireAuth(): void {
        if (!self::checkAuth()) {
            Response::error(Translator::t('api.common.unauthorized'), 401);
        }
        self::verifyCsrf();
    }

    /**
     * Cierra la sesión admin
     */
    public static function logout(): void {
        self::ensureSession();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?? '',
                'secure' => $params['secure'] ?? false,
                'httponly' => $params['httponly'] ?? true,
                'samesite' => $params['samesite'] ?? 'Strict',
            ]);
        }

        session_destroy();
    }
}
