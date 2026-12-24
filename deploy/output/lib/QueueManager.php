<?php
/**
 * Cola de auditorías con límite de concurrencia (auto-worker).
 *
 * El modelo es Pingdom-style SIN daemon:
 *
 * - Al recibir un audit nuevo: si hay slot libre (jobs 'running' <
 *   audit_max_concurrent) se marca como 'running' y se procesa. Si no,
 *   se encola con status='queued' y el cliente ve su posición.
 *
 * - Cuando un request termina de procesar su audit, intenta drenar la
 *   cola: coge el siguiente job 'queued' y lo ejecuta, repitiendo hasta
 *   que no queden jobs o se acerque al límite de tiempo PHP.
 *
 * - Un cron cada 5 min (dead-man switch):
 *     - Mata jobs 'running' que llevan > audit_stale_seconds sin terminar
 *       (asumimos que el proceso PHP murió).
 *     - Si hay jobs 'queued' y slots libres, dispara drain() para
 *       reactivar el flujo.
 *
 * Concurrencia: SQLite serializa escrituras, así que tryAcquireSlot +
 * INSERT no compiten. Dos requests simultáneos ven secuencialmente el
 * mismo count y la condición de race se resuelve por el orden de
 * commits. Con pocos workers concurrentes esto es suficiente.
 */

class QueueManager {
    /**
     * Fallos nuestros, no del sitio analizado. Se guardan como clave y no como
     * texto porque los escribe el cron y los leen personas en otro idioma.
     */
    public const FAIL_STALE = '@scan.fail.stale';
    public const FAIL_ATTEMPTS = '@scan.fail.attempts';
    public const FAIL_SAVE = '@scan.fail.save';
    public const FAIL_RESTORED = '@scan.fail.restored';
    /** El análisis se rompió por dentro: con el mismo sitio volvería a pasar. */
    public const FAIL_INTERNAL = '@scan.fail.internal';

    /** Versión instalada cuando este proceso empezó a sacar trabajos de la cola. */
    private static ?string $startVersion = null;

    /** Análisis que este proceso tiene entre manos. */
    private static ?string $current = null;

    /** Default si no hay override en DB. */
    private const DEFAULT_MAX_CONCURRENT = 3;
    private const DEFAULT_STALE_SECONDS = 180;

    /**
     * Máxima concurrencia actual. Lee de settings, fallback a defaults.
     */
    public static function getMaxConcurrent(): int {
        $defaults = require dirname(__DIR__) . '/config/defaults.php';
        $max = (int) ($defaults['audit_max_concurrent'] ?? self::DEFAULT_MAX_CONCURRENT);
        try {
            $db = Database::getInstance();
            $row = $db->queryOne("SELECT value FROM settings WHERE `key` = 'audit_max_concurrent'");
            if ($row && is_numeric($row['value'])) {
                $max = max(1, (int) $row['value']);
            }
        } catch (Throwable $e) {}
        return $max;
    }

    public static function getStaleSeconds(): int {
        $defaults = require dirname(__DIR__) . '/config/defaults.php';
        return (int) ($defaults['audit_stale_seconds'] ?? self::DEFAULT_STALE_SECONDS);
    }

    /**
     * Busca el último fallo reciente para una URL dentro de la ventana
     * configurada (`audit_failure_cache_minutes`). Si existe, retorna el
     * mensaje de error — el caller puede devolverlo sin reprocesar.
     *
     * Esto protege contra:
     *   - Usuarios que hacen clic repetidamente sobre un sitio caído.
     *   - Widget embebido en un sitio de cliente que genera loops si falla.
     *   - Ataques que intentan abrumar la cola con URLs inválidas.
     *
     * Solo cuentan los fallos en el idioma de quien pregunta: el motivo se
     * guardó ya redactado.
     */
    public static function findRecentFailure(string $url, ?string $lang = null): ?string {
        $defaults = require dirname(__DIR__) . '/config/defaults.php';
        $windowMin = (int) ($defaults['audit_failure_cache_minutes'] ?? 10);
        if ($windowMin <= 0) return null;

        try {
            $db = Database::getInstance();
            $lang ??= Translator::getLang();
            // El idioma se mira en PHP: MySQL devuelve el JSON con otros espacios.
            $rows = array_filter($db->query(
                "SELECT error_message, lead_data_json FROM audit_jobs
                 WHERE url = ? AND status = 'failed' AND completed_at > ?
                 ORDER BY completed_at DESC LIMIT 10",
                [$url, $db->nowMinus($windowMin * 60)]
            ), fn($r) => (json_decode((string) $r['lead_data_json'], true)['lang'] ?? null) === $lang);
            $row = reset($rows);
            if ($row && !empty($row['error_message'])) {
                $msg = $row['error_message'];
                // No envenenamos el cache con errores de infraestructura.
                // Causa raíz del bug v2.2.1: un "Job huérfano…" o "Error
                // guardando el resultado" hacía que la URL apareciera
                // "blacklisteada" 10 min, aunque el sitio estaba ok. La
                // mitigación de aquel commit (panel de rescate manual) era
                // el síntoma — esto es la causa.
                if (self::isInfrastructureError($msg)) return null;
                return self::errorText($msg);
            }
        } catch (Throwable $e) {
            Logger::warning('findRecentFailure falló: ' . $e->getMessage());
        }
        return null;
    }

    /**
     * Decide si un error_message representa un fallo de infraestructura
     * (cosa nuestra) en vez de un fallo del sitio auditado. Para los
     * primeros, no envenenamos el failure-cache: que la próxima request
     * lo intente de nuevo.
     */
    public static function isInfrastructureError(string $msg): bool {
        if ($msg !== '' && $msg[0] === '@') return $msg !== self::FAIL_INTERNAL;
        // Trabajos guardados por versiones anteriores a la 2.8.
        $needles = [
            'Job huérfano',
            'Error guardando',
            'Abandonado tras',
            'proceso PHP murió',
        ];
        foreach ($needles as $n) {
            if (stripos($msg, $n) !== false) return true;
        }
        return false;
    }

    /** Motivo de un fallo, en el idioma de quien lo lee. */
    public static function errorText(?string $stored): string {
        $stored = (string) $stored;
        return str_starts_with($stored, '@') ? Translator::t(substr($stored, 1)) : $stored;
    }

    /**
     * Cuenta cuántas veces una URL ha fallado dentro de la ventana. Útil
     * para detectar URLs "tóxicas" que conviene bloquear temporalmente.
     */
    public static function recentFailureCount(string $url, int $windowMinutes = 30): int {
        try {
            $db = Database::getInstance();
            return (int) $db->scalar(
                "SELECT COUNT(*) FROM audit_jobs
                 WHERE url = ? AND status = 'failed'
                 AND completed_at > ?",
                [$url, $db->nowMinus($windowMinutes * 60)]
            );
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Cuántos jobs están corriendo ahora mismo.
     */
    public static function runningCount(): int {
        $db = Database::getInstance();
        return (int) $db->scalar("SELECT COUNT(*) FROM audit_jobs WHERE status = 'running'");
    }

    /**
     * Condición "queda un hueco libre", para reclamar en la misma sentencia que
     * cuenta. La subconsulta anidada es obligatoria: MySQL no deja leer de la
     * tabla que se está modificando si no se materializa antes.
     *
     * El límite va escrito como número y no como parámetro: PDO lo enviaría como
     * texto y en SQLite cualquier número es menor que cualquier texto.
     */
    private static function freeSlot(): string {
        return "(SELECT n FROM (SELECT COUNT(*) AS n FROM audit_jobs WHERE status = 'running') running_now) < " . self::getMaxConcurrent();
    }

    /**
     * Ocupa un hueco de la cola para un análisis que corre dentro de la propia
     * petición (el comparador). Contar e insertar van en una sola sentencia:
     * por muchas peticiones simultáneas que lleguen no se supera el límite.
     *
     * Quien lo use debe cerrar con markCompleted() o markFailed().
     */
    public static function reserveSlot(string $auditId, string $url, array $leadData, string $ip): bool {
        self::reapStaleRunning();
        $now = date('Y-m-d H:i:s');
        return Database::getInstance()->execute(
            "INSERT INTO audit_jobs (audit_id, url, lead_data_json, status, ip_address, attempts, created_at, started_at)
             SELECT ?, ?, ?, 'running', ?, 1, ?, ?
             FROM (SELECT 1 AS uno) x
             WHERE " . self::freeSlot(),
            [$auditId, $url, json_encode($leadData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $ip, $now, $now]
        ) > 0;
    }

    /**
     * Intenta reservar un slot y, si lo consigue, inserta el job
     * directamente como 'running'. Si no hay slot, encola como 'queued'.
     *
     * Retorna:
     *   - ['status' => 'running', 'position' => 0]   si consiguió slot
     *   - ['status' => 'queued',  'position' => N]   si quedó en cola
     */
    public static function enqueueOrStart(string $auditId, string $url, array $leadData, string $ip): array {
        $db = Database::getInstance();
        $leadJson = json_encode($leadData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        // Cleanup previo: matar huérfanos antes de evaluar concurrencia
        self::reapStaleRunning();

        $running = self::runningCount();
        $max = self::getMaxConcurrent();

        if ($running < $max) {
            $now = self::phpNow();
            $db->execute(
                "INSERT INTO audit_jobs (audit_id, url, lead_data_json, status, ip_address, started_at) VALUES (?, ?, ?, 'running', ?, $now)",
                [$auditId, $url, $leadJson, $ip]
            );
            return ['status' => 'running', 'position' => 0];
        }

        $db->execute(
            "INSERT INTO audit_jobs (audit_id, url, lead_data_json, status, ip_address) VALUES (?, ?, ?, 'queued', ?)",
            [$auditId, $url, $leadJson, $ip]
        );
        $position = self::getPosition($auditId);
        return ['status' => 'queued', 'position' => $position];
    }

    /**
     * Encola el job SIEMPRE como 'queued' (nunca 'running'), sin intentar
     * arrancarlo inline. Pensado para arquitectura queue-only donde el
     * scan corre exclusivamente en un drain worker (cron o kick async),
     * NO en el mismo proceso PHP que recibió el POST /audit.
     *
     * Beneficio: el worker que atiende /audit responde en milisegundos y
     * queda libre. El admin / dashboard / otros endpoints no compiten con
     * un scan de 30-45s por la misma sesión PHP o por workers escasos.
     */
    public static function enqueue(string $auditId, string $url, array $leadData, string $ip): array {
        $db = Database::getInstance();
        $leadJson = json_encode($leadData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        self::reapStaleRunning();

        $db->execute(
            "INSERT INTO audit_jobs (audit_id, url, lead_data_json, status, ip_address) VALUES (?, ?, ?, 'queued', ?)",
            [$auditId, $url, $leadJson, $ip]
        );
        $position = self::getPosition($auditId);
        return ['status' => 'queued', 'position' => $position];
    }

    /**
     * Arranca el procesado de la cola en segundo plano, sin esperar al cron.
     * Lo llama /api/audit después de encolar, y el sondeo del progreso mientras
     * el trabajo siga esperando.
     *
     *   1. `php cron/drain-queue.php` en background, si se ha comprobado que el
     *      PHP de consola existe y puede abrir la base de datos.
     *   2. Si no, una petición HTTP a la propia app que se corta enseguida; el
     *      script sigue gracias a `ignore_user_abort(true)`.
     *
     * @param bool $alsoHttp Usar también la vía HTTP: el trabajo lleva rato
     *                       esperando y la consola no lo está sacando.
     */
    public static function kickDrain(bool $alsoHttp = false): void {
        $php = self::phpCli();
        if ($php !== null) {
            @shell_exec(sprintf('%s %s > /dev/null 2>&1 &', escapeshellarg($php), escapeshellarg(self::drainScript())));
            if (!$alsoHttp) return;
        }
        try {
            SelfCall::get('/cron/drain-queue.php', 'drain');
        } catch (Throwable $e) {
            Logger::warning('No se pudo arrancar la cola por HTTP: ' . $e->getMessage());
        }
    }

    /**
     * PHP de consola que sirve para procesar la cola, o null si no hay ninguno.
     *
     * `shell_exec` no avisa si el comando no existe, si es otro PHP (en muchos
     * hostings `php` es una versión vieja) o si le falta la extensión de la
     * base de datos: la cola se quedaba parada sin ningún error. Se prueba con
     * `--check` y se recuerda el resultado un rato.
     */
    public static function phpCli(bool $fresh = false): ?string {
        if (!function_exists('shell_exec') || self::isFunctionDisabled('shell_exec') || !is_file(self::drainScript())) return null;

        $cache = new Cache();
        $known = $fresh ? null : $cache->getByName('php_cli');
        if (is_array($known)) return $known['bin'] !== '' ? $known['bin'] : null;

        $v = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $vv = PHP_MAJOR_VERSION . PHP_MINOR_VERSION;
        $paths = array_filter(array_unique([
            PHP_BINDIR . '/php', "/usr/bin/php$v",
            "/opt/cpanel/ea-php$vv/root/usr/bin/php", "/opt/alt/php$vv/usr/bin/php",
            "/usr/local/lsws/lsphp$vv/bin/php", '/usr/local/bin/php', '/usr/bin/php',
        ]), fn($p) => @is_executable($p));

        foreach (['php', ...$paths] as $bin) {
            $out = (string) @shell_exec(sprintf('%s %s --check 2>/dev/null', escapeshellarg($bin), escapeshellarg(self::drainScript())));
            if (str_contains($out, self::CLI_OK)) {
                $cache->setByName('php_cli', ['bin' => $bin], 3600);
                return $bin;
            }
        }
        $cache->setByName('php_cli', ['bin' => ''], 600);
        Logger::warning('Ningún PHP de consola puede procesar la cola: se usarán peticiones HTTP propias.');
        return null;
    }

    /** Respuesta de `drain-queue.php --check` cuando todo está listo. */
    public const CLI_OK = 'drain-queue:ok';

    private static function drainScript(): string {
        return dirname(__DIR__) . '/cron/drain-queue.php';
    }

    /** `app_url` tal como la guardó el admin, o null si falta o no es una URL. */
    public static function configuredBaseUrl(): ?string {
        try {
            // CUIDADO: Database::setting($key, $value) es un SETTER (upsert),
            // no un getter. Para leer settings, scalar().
            $base = rtrim(trim((string) Database::getInstance()->scalar(
                "SELECT value FROM settings WHERE `key` = 'app_url'"
            )), '/');
            return preg_match('#^https?://[^/\s]#i', $base) ? $base : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * URL base pública de la app: `app_url`, o la de la petición actual.
     *
     * La segunda sale de la cabecera Host, que la elige quien llama: sirve para
     * mostrar o comprobar, nunca para enviarle un secreto (ver SelfCall).
     */
    public static function appBaseUrl(): string {
        $configured = self::configuredBaseUrl();
        if ($configured !== null) return $configured;

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if (!preg_match('/^(?:[a-z0-9.-]+|\[[0-9a-f:.]+\])(?::\d{1,5})?$/i', $host)) {
            $host = (string) ($_SERVER['SERVER_NAME'] ?? '') ?: 'localhost';
        }
        // Instalación en una subcarpeta (dominio.com/audit/api/…).
        $path = preg_match('#^(/.+?)/(?:api|cron)/#', (string) ($_SERVER['SCRIPT_NAME'] ?? ''), $m) ? $m[1] : '';
        return "$scheme://$host$path";
    }

    /**
     * Resuelve el token de cron — del .env si está, si no de la tabla
     * settings, si no genera uno aleatorio y lo persiste en settings.
     * Esto desbloquea instalaciones donde el admin no configuró
     * CRON_SECRET_TOKEN: la cola se procesa igual.
     *
     * El drain-queue.php usa el mismo helper para validar el token.
     */
    public static function ensureCronToken(): string {
        $envToken = function_exists('env') ? env('CRON_SECRET_TOKEN', '') : '';
        if ($envToken !== '' && $envToken !== 'cambiar-este-token') {
            return $envToken;
        }
        try {
            $db = Database::getInstance();
            $row = $db->queryOne("SELECT value FROM settings WHERE `key` = 'cron_secret_token'");
            if ($row && !empty($row['value'])) return (string) $row['value'];

            // Generar uno nuevo + persistir en settings
            $token = bin2hex(random_bytes(16));
            $db->setting('cron_secret_token', $token);
            return $token;
        } catch (Throwable $e) {
            return '';
        }
    }

    /** Detecta si una función PHP está en `disable_functions`. */
    private static function isFunctionDisabled(string $name): bool {
        $disabled = explode(',', (string) ini_get('disable_functions'));
        return in_array($name, array_map('trim', $disabled), true);
    }

    /**
     * Posición FIFO del job en la cola (1-indexed). 0 si ya está running.
     */
    public static function getPosition(string $auditId): int {
        $db = Database::getInstance();
        $job = $db->queryOne("SELECT status, created_at FROM audit_jobs WHERE audit_id = ?", [$auditId]);
        if (!$job) return 0;
        if ($job['status'] !== 'queued') return 0;

        $before = (int) $db->scalar(
            "SELECT COUNT(*) FROM audit_jobs WHERE status = 'queued' AND created_at < ?",
            [$job['created_at']]
        );
        return $before + 1;
    }

    /**
     * Tras restaurar un respaldo: los trabajos que estaban a medias cuando se
     * hizo ya no los procesa nadie. Los "running" bloqueaban la cola hasta
     * caducar y los "queued" repetían análisis pedidos hace días.
     */
    public static function dropJobsBefore(string $utc): int {
        $db = Database::getInstance();
        return $db->execute(
            "UPDATE audit_jobs SET status = 'failed', completed_at = ?, error_message = ?
             WHERE status IN ('queued', 'running') AND created_at < ?",
            [date('Y-m-d H:i:s'), self::FAIL_RESTORED, $utc]
        );
    }

    /**
     * Cuántos jobs hay encolados ahora mismo.
     */
    public static function queuedCount(): int {
        $db = Database::getInstance();
        return (int) $db->scalar("SELECT COUNT(*) FROM audit_jobs WHERE status = 'queued'");
    }

    /**
     * Hora de PHP como literal SQL. Los vencimientos se calculan en PHP: si el
     * servidor de la base lleva otra hora, no se pueden mezclar los dos relojes.
     */
    private static function phpNow(): string {
        return "'" . date('Y-m-d H:i:s') . "'";
    }

    public static function markCompleted(string $auditId): void {
        try {
            $db = Database::getInstance();
            $now = self::phpNow();
            $db->execute(
                "UPDATE audit_jobs SET status = 'completed', completed_at = $now WHERE audit_id = ?",
                [$auditId]
            );
        } catch (Throwable $e) {
            Logger::warning('QueueManager markCompleted falló: ' . $e->getMessage());
        }
    }

    public static function markFailed(string $auditId, string $error): void {
        try {
            $db = Database::getInstance();
            $now = self::phpNow();
            $db->execute(
                "UPDATE audit_jobs SET status = 'failed', completed_at = $now, error_message = ? WHERE audit_id = ?",
                [mb_substr($error, 0, 500), $auditId]
            );
        } catch (Throwable $e) {
            Logger::warning('QueueManager markFailed falló: ' . $e->getMessage());
        }
    }

    /**
     * Toma el siguiente job 'queued' y lo promueve a 'running' atómicamente.
     * Retorna null si no hay jobs o si la cola no debería avanzar (límite).
     */
    public static function dequeueNext(): ?array {
        $db = Database::getInstance();

        try {
            // Salida rápida; el límite de verdad lo impone el UPDATE de abajo.
            $running = (int) $db->scalar("SELECT COUNT(*) FROM audit_jobs WHERE status = 'running'");
            $max = self::getMaxConcurrent();
            if ($running >= $max) return null;

            // Loop: leemos el primer 'queued', intentamos claim atómico con
            // UPDATE condicional (`AND status='queued'`). Si rowCount() es 0,
            // otro worker se lo llevó — probamos con el siguiente. Sin esto,
            // dos drainers (cron + kickDrain) toman el mismo job, lo procesan
            // doble, y el segundo INSERT en `audits` falla con PK duplicada
            // → envenena el failure-cache. Causa raíz del bug v2.2.1 que
            // mitigamos con el panel de rescate.
            $defaults = require dirname(__DIR__) . '/config/defaults.php';
            $maxAttempts = (int) ($defaults['audit_max_attempts'] ?? 3);
            $maxProbes = 20;  // defensa anti loop infinito
            for ($i = 0; $i < $maxProbes; $i++) {
                $job = $db->queryOne(
                    "SELECT * FROM audit_jobs WHERE status = 'queued' ORDER BY created_at ASC, id ASC LIMIT 1"
                );
                if (!$job) return null;

                $now = self::phpNow();
                if (((int) $job['attempts']) >= $maxAttempts) {
                    // El job ya gastó sus intentos — claim condicional para
                    // marcarlo failed y seguir.
                    $marked = $db->execute(
                        "UPDATE audit_jobs SET status = 'failed', error_message = ?, completed_at = $now WHERE id = ? AND status = 'queued'",
                        [self::FAIL_ATTEMPTS, $job['id']]
                    );
                    if ($marked > 0) {
                        AuditProgress::failed($job['audit_id'], self::FAIL_ATTEMPTS);
                    }
                    continue;
                }

                // Claim atómico: solo gana el primer worker que ejecute el
                // UPDATE, y solo si sigue habiendo hueco. rowCount=1 → es
                // nuestro; rowCount=0 → otro worker se adelantó.
                $claimed = $db->execute(
                    "UPDATE audit_jobs SET status = 'running', started_at = $now, attempts = attempts + 1
                     WHERE id = ? AND status = 'queued' AND " . self::freeSlot(),
                    [$job['id']]
                );
                if ($claimed === 0) {
                    if (self::runningCount() >= $max) return null;
                    continue;
                }

                $job['status'] = 'running';
                $job['attempts'] = ((int) $job['attempts']) + 1;
                $job['started_at'] = date('Y-m-d H:i:s');
                return $job;
            }
            // Si tras 20 probes no logramos claim, probablemente hay
            // contention extrema o jobs corruptos — el cron volverá a probar.
            return null;
        } catch (Throwable $e) {
            Logger::error('dequeueNext falló: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Marca como 'failed' los jobs 'running' que llevan demasiado tiempo
     * (proceso muerto). Retorna cuántos mató.
     */
    public static function reapStaleRunning(): int {
        try {
            $db = Database::getInstance();
            $stale = self::getStaleSeconds();
            $now = self::phpNow();
            // Threshold computado en PHP — evita dialect-specific date math
            // (SQLite: datetime('now', '-N seconds'); MySQL: DATE_SUB(NOW(), INTERVAL N SECOND)).
            $threshold = date('Y-m-d H:i:s', time() - $stale);
            $count = $db->execute(
                "UPDATE audit_jobs SET status = 'failed', error_message = ?, completed_at = $now WHERE status = 'running' AND started_at IS NOT NULL AND started_at < ?",
                [self::FAIL_STALE, $threshold]
            );
            if ($count > 0) {
                Logger::warning("Reaped $count stale audit jobs");
                // Marcar también el AuditProgress de estos jobs como 'failed'
                // para que el frontend deje de hacer polling indefinidamente
                $recentThreshold = date('Y-m-d H:i:s', time() - 60);
                $staleJobs = $db->query(
                    "SELECT audit_id FROM audit_jobs WHERE status = 'failed' AND error_message = ? AND completed_at > ?",
                    [self::FAIL_STALE, $recentThreshold]
                );
                foreach ($staleJobs as $j) {
                    AuditProgress::failed($j['audit_id'], self::FAIL_STALE);
                }
            }
            return $count;
        } catch (Throwable $e) {
            Logger::warning('reapStaleRunning falló: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Drena la cola procesando jobs 'queued' uno tras otro mientras:
     *  - haya jobs en cola
     *  - haya slots libres
     *  - no se pase del tiempo máximo
     *
     * El caller (audit.php al terminar un audit o el cron) invoca esto
     * para mantener la cola fluyendo sin necesidad de daemon.
     *
     * NOTA: cada job ejecuta un AuditOrchestrator completo (~40s). Por
     * eso maxSeconds debe dejar margen al set_time_limit del caller.
     */
    public static function drain(int $maxSeconds = 90): int {
        $processed = 0;
        $deadline = time() + $maxSeconds;
        self::$startVersion ??= AppVersion::onDisk();

        self::watchFatalErrors();
        while (time() < $deadline) {
            if (self::appWasUpdated()) {
                // Este proceso sigue con el código anterior: que sigan otros.
                self::kickDrain();
                break;
            }
            self::reapStaleRunning();
            $job = self::dequeueNext();
            if (!$job) break; // cola vacía o límite alcanzado

            self::$current = $job['audit_id'];
            try {
                self::processJob($job);
                $processed++;
            } catch (Throwable $e) {
                Logger::error('drain processJob falló: ' . $e->getMessage(), ['audit_id' => $job['audit_id']]);
                self::markFailed($job['audit_id'], self::FAIL_INTERNAL);
                AuditProgress::failed($job['audit_id'], self::FAIL_INTERNAL);
            }
            self::$current = null;
        }
        return $processed;
    }

    /**
     * Quedarse sin memoria o sin tiempo no se puede capturar con try/catch: el
     * proceso moría y el hueco seguía ocupado, con el visitante esperando,
     * hasta que se daba por perdido a los 5 minutos.
     */
    private static function watchFatalErrors(): void {
        static $watching = false;
        if ($watching) return;
        $watching = true;
        register_shutdown_function(function () {
            $error = error_get_last();
            if (self::$current === null || !$error || !($error['type'] & (E_ERROR | E_CORE_ERROR | E_COMPILE_ERROR | E_PARSE))) return;
            $auditId = self::$current;
            self::$current = null;
            // Lo que se liberó al cortar el análisis basta para anotarlo.
            HtmlParser::forget();
            Fetcher::endScan();
            try {
                Logger::error('Análisis cortado: ' . $error['message'], ['audit_id' => $auditId]);
                self::markFailed($auditId, self::FAIL_INTERNAL);
                AuditProgress::failed($auditId, self::FAIL_INTERNAL);
            } catch (Throwable $e) {
                // Lo dará por perdido reapStaleRunning().
            }
        });
    }

    /**
     * ¿Se instaló otra versión mientras este proceso trabajaba? PHP carga las
     * clases sobre la marcha: a partir de ahí mezclaría código de las dos.
     */
    public static function appWasUpdated(): bool {
        return self::$startVersion !== null && AppVersion::onDisk() !== self::$startVersion;
    }

    /** Devuelve a la cola un análisis cortado por una actualización, sin gastarle un intento. */
    private static function requeueAfterUpdate(string $auditId): void {
        $db = Database::getInstance();
        $db->execute(
            "UPDATE audit_jobs SET status = 'queued', started_at = NULL, attempts = CASE WHEN attempts > 0 THEN attempts - 1 ELSE 0 END
             WHERE audit_id = ? AND status = 'running'",
            [$auditId]
        );
        AuditProgress::queued($auditId, self::getPosition($auditId), self::queuedCount());
        Logger::info('Análisis repetido con la versión recién instalada', ['audit_id' => $auditId]);
    }

    /**
     * Ejecuta un job completo: AuditOrchestrator + guardado en DB +
     * notificación email. Actualiza AuditProgress y audit_jobs.
     */
    public static function processJob(array $job): void {
        $auditId = $job['audit_id'];
        $url = $job['url'];
        $leadData = json_decode($job['lead_data_json'] ?? '[]', true) ?: [];
        $ip = $job['ip_address'] ?? 'unknown';

        // Restaurar el idioma del request original. Sin esto, el worker
        // (CLI o HTTP kick) cae al DEFAULT_LANG ('en') y todos los strings
        // del result_json (nombre de métrica, descripción, recomendación,
        // imaginaSolution) acaban en inglés aunque el visitante pidió el
        // scan en español. Ver audit.php donde se persiste `lang` dentro
        // de lead_data_json justo para este momento.
        $jobLang = $leadData['lang'] ?? null;
        if (is_string($jobLang) && $jobLang !== '') {
            Translator::setLang($jobLang);
        }

        // Si otro audit con la misma URL falló mientras este esperaba en cola,
        // no lo re-ejecutamos — devolvemos el mismo error.
        $recentError = self::findRecentFailure($url);
        if ($recentError !== null) {
            self::markFailed($auditId, $recentError);
            AuditProgress::failed($auditId, $recentError);
            return;
        }

        // Límite de attempts — defensa ante loops (hoy attempts solo crece en
        // dequeueNext, pero si en el futuro agregamos retry automático, esto
        // evita que un job problemático se quede dando vueltas para siempre).
        $defaults = require dirname(__DIR__) . '/config/defaults.php';
        $maxAttempts = (int) ($defaults['audit_max_attempts'] ?? 3);
        if (((int) ($job['attempts'] ?? 0)) > $maxAttempts) {
            self::markFailed($auditId, self::FAIL_ATTEMPTS);
            AuditProgress::failed($auditId, self::FAIL_ATTEMPTS);
            return;
        }

        AuditProgress::update($auditId, [
            'status' => 'running',
            'currentStep' => 'init',
            'completedSteps' => 0,
            'totalSteps' => 12,
            'startedAt' => time(),
        ]);

        try {
            $orchestrator = new AuditOrchestrator($url, $leadData, null, $auditId);
            $result = $orchestrator->run();
        } catch (Throwable $e) {
            if (self::appWasUpdated()) {
                self::requeueAfterUpdate($auditId);
                return;
            }
            // Los RuntimeException del análisis explican qué pasa con el sitio y se
            // enseñan al visitante. PDOException también hereda de ahí, pero trae
            // detalles de la base de datos: va con los errores internos.
            if ($e instanceof RuntimeException && !$e instanceof PDOException) {
                self::markFailed($auditId, $e->getMessage());
                AuditProgress::failed($auditId, $e->getMessage());
                return;
            }
            Logger::error('processJob audit error: ' . $e->getMessage(), ['audit_id' => $auditId, 'url' => $url]);
            self::markFailed($auditId, self::FAIL_INTERNAL);
            AuditProgress::failed($auditId, self::FAIL_INTERNAL);
            return;
        }

        if (self::appWasUpdated()) {
            self::requeueAfterUpdate($auditId);
            return;
        }

        try {
            self::saveResult($result, $leadData, $ip);
        } catch (Throwable $e) {
            Logger::error('processJob error guardando: ' . $e->getMessage());
            self::markFailed($auditId, self::FAIL_SAVE);
            AuditProgress::failed($auditId, self::FAIL_SAVE);
            return;
        }

        self::markCompleted($auditId);
        AuditProgress::completed($auditId, 12);

        // Al final: quien espera el informe no espera también al SMTP o al CRM.
        LeadNotifier::captured($auditId, $leadData, (string) ($leadData['origin'] ?? 'public'));
    }

    /** Saca del resultado los datos de la cascada, que se guardan aparte. */
    public static function takePerformance(array &$result): array {
        $extra = $result['extendedPerf'] ?? [];
        $data = [
            'waterfall' => $result['waterfall'] ?? [],
            'crux' => $extra['crux'] ?? null,
            'resourceBreakdown' => $extra['resourceBreakdown'] ?? [],
            'lighthouseAudits' => $extra['lighthouseAudits'] ?? [],
            'lcpElement' => $extra['lcpElement'] ?? null,
            'clsElements' => $extra['clsElements'] ?? [],
            'mainThreadWork' => $extra['mainThreadWork'] ?? [],
            'observed' => $extra['observed'] ?? null,
        ];
        unset($result['waterfall'], $result['extendedPerf']);
        return $data;
    }

    /**
     * Guarda un análisis recién hecho y, si es de un proyecto, pone al día su
     * lista de tareas. Devuelve el informe tal como quedó guardado.
     *
     * @param array $leadData leadName, leadEmail, leadWhatsapp, leadCompany,
     *                        userId, projectId y lang (idioma del informe: la
     *                        caché busca por él).
     */
    public static function saveResult(array $result, array $leadData, string $ip): array {
        $db = Database::getInstance();
        $perfData = self::takePerformance($result);

        $lang = $leadData['lang'] ?? null;
        if (!is_string($lang) || !in_array($lang, Translator::supported(), true)) $lang = Translator::getLang();
        $lead = LeadCapture::clean($leadData);

        $db->execute(
            "INSERT INTO audits (id, url, domain, lead_name, lead_email, lead_whatsapp, lead_company, global_score, global_level, is_wordpress, scan_duration_ms, result_json, waterfall_json, lang, ip_address, user_id, project_id, monitor_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $result['id'], $result['url'], $result['domain'],
                LeadCapture::orNull($lead['leadName']), LeadCapture::orNull($lead['leadEmail']),
                LeadCapture::orNull($lead['leadWhatsapp']), LeadCapture::orNull($lead['leadCompany']),
                $result['globalScore'], $result['globalLevel'],
                $result['isWordPress'] ? 1 : 0, $result['scanDurationMs'],
                JsonStore::encode($result), JsonStore::encode($perfData), $lang, $ip,
                $leadData['userId'] ?? null, $leadData['projectId'] ?? null, $leadData['monitorId'] ?? null,
            ]
        );

        if (!empty($leadData['projectId'])) {
            try {
                Project::reconcileChecklist($db, (int) $leadData['projectId'], Project::flattenMetrics($result));
            } catch (Throwable $e) {
                Logger::warning('Project::reconcileChecklist falló: ' . $e->getMessage());
            }
        }
        return $result;
    }
}
