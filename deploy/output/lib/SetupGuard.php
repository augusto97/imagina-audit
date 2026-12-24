<?php
/**
 * ¿Se puede abrir el asistente de instalación? Lo preguntan sus tres rutas,
 * que son públicas: quien pueda usarlas con la app ya instalada se queda con
 * el panel.
 *
 * La marca data/.installed no basta: se pierde al volver a subir los archivos
 * o si el hosting limpia data/. Sin ella se mira la base, y si la base que dice
 * el .env no responde NO se da por nueva: se pide esperar a que vuelva.
 */
final class SetupGuard
{
    public const INSTALLED = 'installed';
    public const UNREACHABLE = 'unreachable';
    public const FRESH = 'fresh';

    /** Lo escribe deploy/installer.php: demuestra que quien instala es quien subió la app. */
    public static function codePath(): string { return dirname(__DIR__) . '/data/setup-code.php'; }

    public static function flagPath(): string { return dirname(__DIR__) . '/data/.installed'; }

    public static function state(): string
    {
        if (is_file(self::flagPath())) return self::INSTALLED;
        try {
            $db = Database::getInstance();
        } catch (Throwable $e) {
            return self::hasConfiguredDatabase() ? self::UNREACHABLE : self::FRESH;
        }
        try {
            $migrator = new Migrator($db);
            $migrator->bootstrap();
            if (($migrator->status()['totalApplied'] ?? 0) <= 0) return self::FRESH;
            if ((string) env('ADMIN_PASSWORD_HASH', '') === ''
                && !$db->scalar("SELECT value FROM settings WHERE `key` = 'admin_password_hash'")) return self::FRESH;
        } catch (Throwable $e) {
            return self::hasConfiguredDatabase() ? self::UNREACHABLE : self::FRESH;
        }
        self::markInstalled(['restoredFromState' => true, 'note' => 'Reconstructed: app already functional.']);
        return self::INSTALLED;
    }

    /** Corta la petición si la app ya está instalada, su base no responde o falta el código. */
    public static function requireOpen(array $body = []): void
    {
        $state = self::state();
        if ($state === self::INSTALLED) Response::error(Translator::t('setup.done'), 403);
        if ($state === self::UNREACHABLE) Response::error(Translator::t('setup.unreachable'), 503);
        if (!self::codeMatches($body['setupCode'] ?? null)) Response::error(Translator::t('setup.code'), 403);
    }

    public static function codeMatches(mixed $given): bool
    {
        if (!is_file(self::codePath())) return true;
        $code = include self::codePath();
        return is_string($code) && $code !== '' && is_string($given) && hash_equals($code, $given);
    }

    public static function markInstalled(array $data): void
    {
        $flag = self::flagPath();
        @mkdir(dirname($flag), 0755, true);
        @file_put_contents($flag, json_encode(['installedAt' => date('c')] + $data, JSON_PRETTY_PRINT));
        @chmod($flag, 0600);
        @unlink(self::codePath());
    }

    /**
     * ¿El .env apunta a una base de verdad? El de ejemplo trae MySQL sin
     * contraseña, y ese no cuenta.
     */
    private static function hasConfiguredDatabase(): bool
    {
        if (strtolower((string) env('DB_DRIVER', 'sqlite')) === 'mysql') {
            return (string) env('DB_NAME', '') !== '' && (string) env('DB_USER', '') !== '' && (string) env('DB_PASSWORD', '') !== '';
        }
        $file = Database::sqlitePath();
        return $file !== null && is_file($file) && filesize($file) > 0;
    }
}
