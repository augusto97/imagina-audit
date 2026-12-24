<?php
/**
 * Freno a los intentos de contraseña por IP (admin y cuentas de usuario).
 *
 * Espera creciente entre fallos y tope de intentos por ventana. El intento se
 * anota ANTES de comprobar la contraseña: anotándolo después, muchas peticiones
 * simultáneas pasaban todas porque ninguna veía aún los fallos de las otras.
 */
final class LoginThrottle {

    public const WINDOW = 900;
    private const MAX = 15;
    private const BACKOFF = [0, 0, 2, 5, 15, 60, 300];

    public function __construct(
        private Database $db,
        private string $table, // 'login_attempts' | 'user_login_attempts'
        private string $ip,
        private ?string $email = null,
    ) {
        if (!in_array($table, ['login_attempts', 'user_login_attempts'], true)) {
            throw new InvalidArgumentException('Tabla de intentos no válida.');
        }
        // En IPv6 cada conexión dispone de millones de direcciones: se cuenta por red.
        $this->ip = RateLimiter::networkKey($ip);
    }

    /**
     * Anota el intento si se permite.
     *
     * @return array{wait:int, blocked:bool} wait 0 = adelante; si no, segundos
     *         de espera. `blocked` cuando se alcanzó el tope de la ventana.
     */
    public function begin(): array {
        $this->db->execute("DELETE FROM {$this->table} WHERE attempted_at < ?", [$this->db->nowMinus(self::WINDOW)]);
        $row = $this->db->queryOne(
            "SELECT COUNT(*) AS n, MAX(attempted_at) AS last_at FROM {$this->table} WHERE ip_address = ?",
            [$this->ip]
        );
        $attempts = (int) ($row['n'] ?? 0);
        if ($attempts >= self::MAX) return ['wait' => self::WINDOW, 'blocked' => true];

        $delay = self::BACKOFF[min($attempts, count(self::BACKOFF) - 1)];
        $elapsed = !empty($row['last_at']) ? time() - (int) strtotime((string) $row['last_at']) : PHP_INT_MAX;
        if ($elapsed < $delay) return ['wait' => $delay - $elapsed, 'blocked' => false];

        $now = date('Y-m-d H:i:s');
        if ($this->table === 'user_login_attempts') {
            $this->db->execute(
                "INSERT INTO user_login_attempts (ip_address, email, attempted_at) VALUES (?, ?, ?)",
                [$this->ip, mb_substr((string) $this->email, 0, 255), $now]
            );
        } else {
            $this->db->execute("INSERT INTO login_attempts (ip_address, attempted_at) VALUES (?, ?)", [$this->ip, $now]);
        }
        $total = (int) $this->db->scalar("SELECT COUNT(*) FROM {$this->table} WHERE ip_address = ?", [$this->ip]);
        return $total > self::MAX ? ['wait' => self::WINDOW, 'blocked' => true] : ['wait' => 0, 'blocked' => false];
    }

    /** Contraseña correcta: borra los intentos de esta IP. */
    public function succeed(): void {
        $this->db->execute("DELETE FROM {$this->table} WHERE ip_address = ?", [$this->ip]);
    }
}
