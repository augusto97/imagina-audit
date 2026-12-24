<?php
/**
 * Bandeja de salida: correos y webhooks con reintentos.
 *
 * Primero se guarda y luego se envía. Si el SMTP o el CRM fallan en ese
 * momento, el aviso no se pierde: el cron lo reintenta con esperas crecientes
 * y el admin ve en Configuración qué no pudo salir y por qué.
 */
final class Outbox {

    /** Espera antes de cada reintento (segundos). Después se da por fallido. */
    private const BACKOFF = [60, 600, 3600, 6 * 3600, 24 * 3600];

    /** Un envío a medias más de este tiempo es que el proceso murió. */
    private const STALE_SECONDS = 180;

    /** Días que se conservan los envíos terminados. */
    private const KEEP_DAYS = 7;

    /** Envío simulado para las pruebas: recibe la fila y devuelve el error o null. */
    private static ?Closure $transport = null;

    public static function setTransport(?callable $fn): void {
        self::$transport = $fn === null ? null : $fn(...);
    }

    /** @param ?string $expiresAt Pasada esta hora ya no se envía (un enlace que caduca). */
    public static function email(string $to, string $subject, string $body, ?string $auditId = null, ?string $expiresAt = null): ?int {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) return null;
        return self::push('email', $to, $subject, $body, $auditId, $expiresAt);
    }

    public static function webhook(string $url, string $event, array $data, ?string $auditId = null): int {
        $payload = json_encode([
            'event' => $event,
            'id' => bin2hex(random_bytes(12)),
            'createdAt' => gmdate('c'),
        ] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        return self::push('webhook', $url, $event, (string) $payload, $auditId);
    }

    private static function push(string $kind, string $target, string $subject, string $payload, ?string $auditId, ?string $expiresAt = null): int {
        $db = Database::getInstance();
        $now = date('Y-m-d H:i:s');
        $db->execute(
            "INSERT INTO outbox (kind, target, subject, payload, audit_id, status, attempts, next_attempt_at, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, 'pending', 0, ?, ?, ?)",
            [$kind, mb_substr($target, 0, 1024), mb_substr($subject, 0, 255), $payload, $auditId, $now, $expiresAt, $now]
        );
        return (int) $db->lastInsertId();
    }

    /**
     * Envía lo que toque. Nunca lanza: un aviso que falla no puede romper el
     * análisis ni la petición que lo generó.
     *
     * @return array{sent:int, failed:int}
     */
    public static function flush(int $maxSeconds = 20): array {
        $stats = ['sent' => 0, 'failed' => 0];
        $start = microtime(true);
        try {
            $db = Database::getInstance();
            $db->execute(
                "UPDATE outbox SET status = 'pending' WHERE status = 'sending' AND next_attempt_at < ?",
                [$db->nowMinus(self::STALE_SECONDS)]
            );
            while (microtime(true) - $start < $maxSeconds) {
                $now = date('Y-m-d H:i:s');
                $row = $db->queryOne(
                    "SELECT * FROM outbox WHERE status = 'pending' AND next_attempt_at <= ? ORDER BY next_attempt_at, id LIMIT 1",
                    [$now]
                );
                if (!$row) break;
                // Reclamo atómico: el cron y una petición no envían lo mismo dos veces.
                $claimed = $db->execute(
                    "UPDATE outbox SET status = 'sending', attempts = attempts + 1, next_attempt_at = ? WHERE id = ? AND status = 'pending'",
                    [$now, $row['id']]
                );
                if ($claimed < 1) continue;
                $ok = self::finish($db, $row, self::deliver($row));
                $stats[$ok ? 'sent' : 'failed']++;
            }
        } catch (Throwable $e) {
            Logger::warning('Outbox: ' . $e->getMessage());
        }
        return $stats;
    }

    private static function finish(Database $db, array $row, ?string $error): bool {
        $attempts = (int) $row['attempts'] + 1;
        if ($error === null) {
            // El contenido lleva datos de contacto y ya no hace falta.
            $db->execute(
                "UPDATE outbox SET status = 'sent', sent_at = ?, last_error = NULL, payload = '' WHERE id = ?",
                [date('Y-m-d H:i:s'), $row['id']]
            );
            return true;
        }
        $wait = self::BACKOFF[$attempts - 1] ?? null;
        if ($wait !== null && !empty($row['expires_at']) && time() + $wait >= strtotime((string) $row['expires_at'])) $wait = null;
        $db->execute(
            "UPDATE outbox SET status = ?, last_error = ?, next_attempt_at = ? WHERE id = ?",
            [$wait === null ? 'failed' : 'pending', mb_substr($error, 0, 500), date('Y-m-d H:i:s', time() + ($wait ?? 0)), $row['id']]
        );
        Logger::warning("Outbox: {$row['kind']} a {$row['target']} falló (intento $attempts): $error");
        return false;
    }

    /**
     * El motivo lo lee el admin: va en su idioma, no en el de quien provocó el envío.
     *
     * @return string|null Motivo del fallo, o null si salió.
     */
    private static function deliver(array $row): ?string {
        return ReportSummary::inLang(ReportSummary::adminLang(), fn() => self::attempt($row));
    }

    private static function attempt(array $row): ?string {
        try {
            if (!empty($row['expires_at']) && strtotime((string) $row['expires_at']) <= time()) return Translator::t('admin_api.outbox.expired');
            if (self::$transport) return (self::$transport)($row);
            if ($row['kind'] === 'email') {
                return Mailer::send((string) $row['target'], (string) $row['subject'], (string) $row['payload'])
                    ? null : Translator::t('admin_api.outbox.mail_failed');
            }
            $res = self::postJson((string) $row['target'], (string) $row['subject'], (string) $row['payload']);
            return $res['code'] >= 200 && $res['code'] < 300
                ? null
                : ($res['code'] > 0 ? "HTTP {$res['code']}" : $res['error']);
        } catch (Throwable $e) {
            return $e->getMessage();
        }
    }

    /** POST firmado. La firma permite al receptor comprobar que viene de aquí. */
    private static function postJson(string $url, string $event, string $body): array {
        // Misma protección que los análisis: nada de direcciones internas.
        UrlValidator::validate($url);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json; charset=utf-8',
                'User-Agent: ImaginaAudit/' . AppVersion::current(),
                'X-Imagina-Event: ' . preg_replace('/[^a-z._-]/', '', $event),
                'X-Imagina-Signature: sha256=' . hash_hmac('sha256', $body, self::secret()),
            ],
        ]);
        curl_exec($ch);
        $out = ['code' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'error' => curl_error($ch)];
        curl_close($ch);
        return $out;
    }

    /** Clave con la que se firman los webhooks. Se crea la primera vez. */
    public static function secret(): string {
        $db = Database::getInstance();
        $secret = (string) $db->scalar("SELECT value FROM settings WHERE `key` = 'lead_webhook_secret'");
        if ($secret !== '') return $secret;
        $db->settingIfMissing('lead_webhook_secret', bin2hex(random_bytes(24)));
        return (string) $db->scalar("SELECT value FROM settings WHERE `key` = 'lead_webhook_secret'");
    }

    /** Envía una fila concreta ahora mismo (botón de prueba y reintento manual). */
    public static function sendNow(int $id): array {
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT * FROM outbox WHERE id = ? AND status IN ('pending', 'failed')", [$id]);
        if (!$row) return ['ok' => false, 'error' => Translator::t('admin_api.outbox.not_found')];
        $claimed = $db->execute(
            "UPDATE outbox SET status = 'sending', attempts = attempts + 1, next_attempt_at = ? WHERE id = ? AND status = ?",
            [date('Y-m-d H:i:s'), $id, $row['status']]
        );
        if ($claimed < 1) return ['ok' => false, 'error' => Translator::t('admin_api.outbox.not_found')];
        $error = self::deliver($row);
        self::finish($db, $row, $error);
        return ['ok' => $error === null, 'error' => $error];
    }

    /** Últimos envíos con problemas, para el panel. */
    public static function problems(int $limit = 20): array {
        return array_map(fn($r) => [
            'id' => (int) $r['id'],
            'kind' => $r['kind'],
            'target' => $r['target'],
            'subject' => $r['subject'],
            'status' => $r['status'],
            'attempts' => (int) $r['attempts'],
            'error' => $r['last_error'],
            'nextAttemptAt' => $r['status'] === 'failed' ? null : $r['next_attempt_at'],
            'createdAt' => $r['created_at'],
        ], Database::getInstance()->query(
            "SELECT id, kind, target, subject, status, attempts, last_error, next_attempt_at, created_at
             FROM outbox WHERE status = 'failed' OR (status = 'pending' AND attempts > 0) ORDER BY id DESC LIMIT " . max(1, min(100, $limit))
        ));
    }

    public static function prune(): int {
        $db = Database::getInstance();
        return $db->execute("DELETE FROM outbox WHERE status = 'sent' AND created_at < ?", [$db->nowMinus(self::KEEP_DAYS * 86400)])
            + $db->execute("DELETE FROM outbox WHERE status = 'failed' AND created_at < ?", [$db->nowMinus(30 * 86400)]);
    }
}
