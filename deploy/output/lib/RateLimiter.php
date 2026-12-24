<?php
/**
 * Límite de peticiones sobre la tabla `rate_limits`.
 *
 * Cada intento se anota ANTES de contar: con "contar y luego anotar", una
 * ráfaga de peticiones simultáneas leía el mismo contador y pasaba entera.
 *
 * `$key` suele ser la IP, pero puede ser cualquier identificador (una
 * auditoría, una cuenta). La ventana máxima útil es de una hora: las filas más
 * viejas se borran (aquí mismo y en cron/cleanup.php).
 */
class RateLimiter {

    private const MAX_WINDOW = 3600;

    /**
     * Cuenta este intento y dice si está dentro del límite. Los intentos
     * rechazados no cuentan: insistir no alarga la espera.
     *
     * @param ?string $mark Marca del intento, por si luego hay que retirarlo.
     */
    public static function allow(string $endpoint, string $key, int $max, int $windowSeconds = self::MAX_WINDOW, ?string &$mark = null): bool {
        $mark = self::record($endpoint, $key);
        if (self::count($endpoint, $key, $windowSeconds) <= $max) return true;
        self::forget($key, $mark);
        return false;
    }

    /** Retira un intento concreto. */
    public static function forget(string $key, string $mark): void {
        Database::getInstance()->execute(
            "DELETE FROM rate_limits WHERE ip_address = ? AND endpoint = ?",
            [self::networkKey($key), $mark]
        );
    }

    /**
     * Anota un intento sin comprobar nada. Cada fila lleva una marca propia
     * tras "#" para poder retirarla sin tocar las de otras peticiones.
     */
    public static function record(string $endpoint, string $key): string {
        $db = Database::getInstance();
        // Limpieza ocasional: basta para que la tabla no crezca entre crons.
        if (random_int(1, 50) === 1) {
            $db->execute("DELETE FROM rate_limits WHERE request_time < ?", [$db->nowMinus(self::MAX_WINDOW)]);
        }
        $mark = $endpoint . '#' . bin2hex(random_bytes(8));
        $db->execute(
            "INSERT INTO rate_limits (ip_address, endpoint, request_time) VALUES (?, ?, ?)",
            [self::networkKey($key), $mark, date('Y-m-d H:i:s')]
        );
        return $mark;
    }

    /** Intentos dentro de la ventana. */
    public static function count(string $endpoint, string $key, int $windowSeconds = self::MAX_WINDOW): int {
        $db = Database::getInstance();
        return (int) $db->scalar(
            "SELECT COUNT(*) FROM rate_limits WHERE ip_address = ? AND endpoint LIKE ? AND request_time >= ?",
            [self::networkKey($key), "$endpoint#%", $db->nowMinus(min($windowSeconds, self::MAX_WINDOW))]
        );
    }

    /** Olvida los intentos (p. ej. tras un acceso correcto). */
    public static function clear(string $endpoint, string $key): void {
        Database::getInstance()->execute(
            "DELETE FROM rate_limits WHERE ip_address = ? AND endpoint LIKE ?",
            [self::networkKey($key), "$endpoint#%"]
        );
    }

    /** IP del visitante, tal como la usa el resto de la aplicación. */
    public static function ip(): string {
        return ClientIp::get();
    }

    /**
     * Una conexión IPv6 dispone de una red /64 entera, así que se cuenta por
     * red. La columna admite 64 caracteres; lo que no quepa se resume.
     */
    public static function networkKey(string $key): string {
        if (filter_var($key, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $bin = (string) inet_pton($key);
            // ::ffff:a.b.c.d es una IPv4 escrita como IPv6.
            if (!str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff")) {
                return inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8)) . '/64';
            }
        }
        return strlen($key) <= 64 ? $key : hash('sha256', $key);
    }
}
