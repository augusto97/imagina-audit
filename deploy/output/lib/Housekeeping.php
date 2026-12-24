<?php
/**
 * Limpieza y puesta al día.
 *
 * Cada tarea tiene su propio cron, pero muchos hostings solo tienen programado
 * el de la cola: entonces las IP no caducaban, los registros crecían y la base
 * de vulnerabilidades envejecía. Por eso ese cron llama a tick(), que hace la
 * tarea que lleve demasiado sin hacerse.
 */
final class Housekeeping {

    /** Segundos sin hacerse a partir de los que la hace el cron de la cola. */
    private const OVERDUE = [
        'cleanup' => 26 * 3600,
        'update-vulnerabilities' => 30 * 3600,
        'vacuum' => 8 * 86400,
        'refresh-plugin-vault' => 35 * 86400,
    ];

    /** Cada cuántos días se copia sola la base: 0 = nunca. */
    public static function backupDays(): int {
        $days = Database::getInstance()->scalar("SELECT value FROM settings WHERE `key` = 'backup_auto_days'");
        return is_numeric($days) ? (int) $days : 7;
    }

    /** Una tarea pendiente como mucho, y solo si no hay análisis esperando. */
    public static function tick(): ?string {
        if (QueueManager::queuedCount() > 0 || QueueManager::runningCount() > 0) return null;
        $tasks = self::OVERDUE;
        if (!isset(CronHealth::catalog()['vacuum'])) unset($tasks['vacuum']); // MySQL
        // Una hora de margen: que la copia diaria no se retrase un poco cada día.
        if ($days = self::backupDays()) $tasks = ['backup' => $days * 86400 - 3600] + $tasks;
        foreach ($tasks as $task => $max) {
            $last = strtotime((string) (CronHealth::getLastRun($task)['at'] ?? '')) ?: 0;
            if (time() - $last < $max) continue;
            // Se anota antes: si algo la corta a la mitad, no se repite cada 5 minutos.
            CronHealth::markRun($task, null, 'started');
            try {
                match ($task) {
                    'backup' => self::backup(),
                    'cleanup' => self::cleanup(),
                    'update-vulnerabilities' => self::vulnerabilities(),
                    'vacuum' => self::vacuum(),
                    'refresh-plugin-vault' => self::pluginVault(),
                };
            } catch (Throwable $e) {
                Logger::warning("Housekeeping $task: " . $e->getMessage());
                CronHealth::markRun($task, null, 'error');
            }
            return $task;
        }
        return null;
    }

    public static function backup(): void {
        @set_time_limit(600);
        $path = Backup::create(Database::getInstance(), true);
        CronHealth::markRun('backup', null, basename($path));
        Logger::info('Copia automática: ' . basename($path));
    }

    public static function vulnerabilities(): array {
        $stats = VulnerabilityUpdater::run();
        CronHealth::markRun('update-vulnerabilities', null, "new={$stats['new']} updated={$stats['updated']} checked={$stats['checked']}");
        return $stats;
    }

    /** @return array<string, ?array> Estado de cada plugin, o null si no se pudo descargar. */
    public static function pluginVault(): array {
        $results = [];
        foreach (array_keys(PluginVault::catalog()) as $slug) $results[$slug] = PluginVault::check($slug);
        CronHealth::markRun('refresh-plugin-vault', null, implode(',', array_map(fn($slug) => $slug . '=' . ($results[$slug] ? 'ok' : 'fail'), array_keys($results))));
        return $results;
    }

    /** Compacta la base (solo SQLite; MySQL reutiliza el espacio por su cuenta). */
    public static function vacuum(): ?array {
        $db = Database::getInstance();
        if ($db->driver() === 'mysql') return null;
        $size = fn() => (int) $db->scalar('SELECT page_count * page_size FROM pragma_page_count(), pragma_page_size()');
        $before = $size();
        $start = microtime(true);
        $db->getPdo()->exec('VACUUM');
        $db->getPdo()->exec('ANALYZE');
        $ms = (int) round((microtime(true) - $start) * 1000);
        $after = $size();
        CronHealth::markRun('vacuum', intdiv($ms, 1000), 'saved=' . round(($before - $after) / 1024, 1) . 'KB');
        return ['before' => $before, 'after' => $after, 'elapsedMs' => $ms];
    }

    /** Borra lo caducado: límites, trabajos, informes viejos, IP, caché y registros. */
    public static function cleanup(): array {
        $stats = ['rate_limits' => 0, 'login_attempts' => 0, 'audit_jobs' => 0, 'audits_retention' => 0, 'ips' => 0, 'orphans' => 0, 'outbox' => 0, 'password_resets' => 0, 'cache_files' => 0, 'log_files' => 0, 'errors' => []];
        $defaults = require dirname(__DIR__) . '/config/defaults.php';
        $db = Database::getInstance();
        // Cada paso por su cuenta: que falle uno no debe impedir los demás.
        $step = function (string $name, callable $fn) use (&$stats): void {
            try {
                $stats[$name] = (int) $fn();
            } catch (Throwable $e) {
                $stats['errors'][] = "$name: " . $e->getMessage();
            }
        };

        $step('rate_limits', fn() => $db->execute('DELETE FROM rate_limits WHERE request_time < ?', [$db->nowMinus(3600)]));
        $step('login_attempts', fn() => array_sum(array_map(
            fn($table) => $db->execute("DELETE FROM $table WHERE attempted_at < ?", [$db->nowMinus(LoginThrottle::WINDOW)]),
            ['login_attempts', 'user_login_attempts']
        )));
        // El resultado ya está en `audits`: la cola no necesita recordarlo.
        $step('audit_jobs', function () use ($db, $defaults) {
            $days = (int) ($defaults['audit_jobs_retention_days'] ?? 7);
            return $days > 0
                ? $db->execute("DELETE FROM audit_jobs WHERE status IN ('completed', 'failed') AND completed_at < ?", [$db->nowMinus($days * 86400)])
                : 0;
        });
        // Retención de informes, si el admin la activó. Los fijados se quedan.
        $step('audits_retention', function () use ($db, $defaults) {
            $setting = fn(string $key) => $db->scalar('SELECT value FROM settings WHERE `key` = ?', [$key]);
            $enabled = $setting('audits_retention_enabled');
            $enabled = $enabled === null || $enabled === false ? (bool) ($defaults['audits_retention_enabled'] ?? false) : filter_var($enabled, FILTER_VALIDATE_BOOLEAN);
            $months = $setting('audits_retention_months');
            $months = is_numeric($months) ? (int) $months : (int) ($defaults['audits_retention_months'] ?? 6);
            if (!$enabled || $months < 1) return 0;
            $n = $db->execute(
                'DELETE FROM audits WHERE created_at < ? AND is_pinned = 0
                 AND NOT EXISTS (SELECT 1 FROM proposals p WHERE p.audit_id = audits.id)',
                [$db->nowMinus($months * 30 * 86400)]
            );
            if ($n > 0) Logger::info("Retención: eliminados $n informes de más de $months meses");
            return $n;
        });
        // Datos personales: después de la retención, para barrer también sus restos.
        $step('orphans', fn() => AuditData::sweepOrphans($db));
        $step('ips', fn() => AuditData::forgetIps($db));
        $step('outbox', fn() => Outbox::prune());
        $step('password_resets', fn() => PasswordReset::prune());

        $root = dirname(__DIR__);
        $step('cache_files', function () use ($root) {
            $cutoff = time() - (int) env('CACHE_TTL_SECONDS', 86400);
            $old = array_filter([...(glob("$root/cache/*.json") ?: []), ...(glob("$root/cache/og-*.png") ?: [])], fn($f) => filemtime($f) < $cutoff);
            return count(array_filter($old, fn($f) => @unlink($f)));
        });
        $step('log_files', function () use ($root) {
            $count = fn() => count(glob("$root/logs/*.log") ?: []);
            $before = $count();
            Logger::rotate();
            Logger::scrubOldValues();
            return max(0, $before - $count());
        });

        CronHealth::markRun('cleanup', null, self::line($stats));
        return $stats;
    }

    /** Resumen de una línea para el registro del cron. */
    public static function line(array $stats): string {
        $parts = [];
        foreach ($stats as $key => $value) $parts[] = "$key=" . (is_array($value) ? count($value) : $value);
        return implode(' ', $parts);
    }
}
