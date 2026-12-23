<?php
/**
 * Peticiones HTTP que la app se hace a sí misma (arrancar la cola, instalar
 * una actualización).
 *
 * Dos reglas:
 *
 *   - Nunca viaja el token de los cron. Cada llamada lleva un pase firmado que
 *     caduca en minutos y solo sirve para una acción.
 *   - Solo se confía en `app_url` (lo escribe el admin). Si no está, la
 *     dirección saldría de la cabecera Host, que la elige quien hace la
 *     petición: en ese caso se conecta a la IP y el puerto de este servidor y
 *     el Host solo indica qué sitio atender.
 */
final class SelfCall {

    private const TICKET_SECONDS = 120;

    /** Pase temporal para una acción ("drain", "update-auto"…). */
    public static function ticket(string $purpose): string {
        $expires = time() + self::TICKET_SECONDS;
        return $expires . '.' . self::sign($purpose, $expires);
    }

    public static function verify(string $purpose, mixed $ticket): bool {
        if (!is_string($ticket) || !preg_match('/^(\d{10})\.([0-9a-f]{64})$/', $ticket, $m)) return false;
        $expires = (int) $m[1];
        if ($expires < time() || $expires > time() + self::TICKET_SECONDS) return false;
        try {
            return hash_equals(self::sign($purpose, $expires), $m[2]);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * GET a una ruta propia.
     *
     * @param array $query Se añade `ticket` si se indica $purpose.
     * @return array{code:int, body:string, error:string, url:string, source:string}
     */
    public static function get(string $path, ?string $purpose = null, array $query = [], int $timeoutMs = 1000, int $connectMs = 500): array {
        $to = self::target();
        $url = $to['base'] . $path . ($query ? '?' . http_build_query($query) : '');
        $out = ['code' => 0, 'body' => '', 'error' => '', 'url' => $url, 'source' => $to['source']];
        if (!function_exists('curl_init')) return ['error' => 'cURL no disponible'] + $out;

        if ($purpose !== null) {
            $query['ticket'] = self::ticket($purpose);
            $url = $to['base'] . $path . '?' . http_build_query($query);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT_MS => $connectMs,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_PROXY => '',
            // El propio servidor puede tener un certificado para otro nombre.
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        if ($to['connect'] !== null) curl_setopt($ch, CURLOPT_CONNECT_TO, ['::' . $to['connect']]);
        $body = curl_exec($ch);
        $out['code'] = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $out['body'] = is_string($body) ? $body : '';
        $out['error'] = curl_error($ch);
        curl_close($ch);
        return $out;
    }

    /**
     * Dirección base y a qué servidor conectarse de verdad.
     *
     * @return array{base:string, connect:?string, source:string}
     */
    public static function target(): array {
        $configured = QueueManager::configuredBaseUrl();
        if ($configured !== null) return ['base' => $configured, 'connect' => null, 'source' => 'app_url'];

        $base = QueueManager::appBaseUrl();
        $addr = (string) ($_SERVER['SERVER_ADDR'] ?? '');
        if (filter_var($addr, FILTER_VALIDATE_IP) === false) $addr = '127.0.0.1';
        if (str_contains($addr, ':')) $addr = "[$addr]";
        $port = (int) ($_SERVER['SERVER_PORT'] ?? 0);
        if ($port < 1 || $port > 65535) $port = str_starts_with($base, 'https:') ? 443 : 80;
        return ['base' => $base, 'connect' => "$addr:$port", 'source' => 'servidor'];
    }

    private static function sign(string $purpose, int $expires): string {
        return hash_hmac('sha256', "$purpose|$expires", self::secret());
    }

    /** Clave propia, distinta del token de los cron: adivinar una no da la otra. */
    private static function secret(): string {
        $db = Database::getInstance();
        $read = fn() => (string) $db->scalar("SELECT value FROM settings WHERE `key` = 'self_call_secret'");
        $secret = $read();
        if (strlen($secret) < 64) {
            $db->settingIfMissing('self_call_secret', bin2hex(random_bytes(32)));
            $secret = $read();
        }
        if (strlen($secret) < 64) throw new RuntimeException('No se pudo crear la clave de llamadas internas.');
        return $secret;
    }
}
