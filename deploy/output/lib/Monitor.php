<?php
/**
 * Vigilancia: repite el análisis de un sitio cada semana o cada mes, lo compara
 * con el anterior y avisa si algo empeora.
 *
 * Usa la misma cola que las demás auditorías. No necesita cron propio: el de
 * la cola llama a enqueueDue() antes de procesar y a collect() después.
 */
final class Monitor {

    public const FREQUENCIES = ['weekly', 'monthly'];
    /** changes = solo si hay novedades; always = en cada revisión. */
    public const NOTIFY = ['changes', 'always'];
    public const MAX_EMAILS = 5;

    /** Un análisis en cola más de este tiempo se da por perdido. */
    private const LOST_SECONDS = 6 * 3600;
    private const KEEP_RUNS = 60;
    /** Informes completos que se conservan; de las anteriores queda el resumen. */
    private const KEEP_REPORTS = 12;

    private Database $db;

    public function __construct(?Database $db = null) {
        $this->db = $db ?? Database::getInstance();
    }

    // ─── Panel ─────────────────────────────────────────────────────

    public function all(): array {
        $out = [];
        foreach ($this->db->query("SELECT * FROM monitors ORDER BY name, id") as $m) $out[] = $this->publicRow($m);
        return $out;
    }

    public function get(int $id): ?array {
        $m = $this->db->queryOne("SELECT * FROM monitors WHERE id = ?", [$id]);
        return $m ? $this->publicRow($m) + $this->detail($m) : null;
    }

    /** Vista del cliente: evolución y cambios, sin correos ni datos internos. */
    public function getShared(string $token): ?array {
        if (!preg_match('/^[0-9a-f]{40}$/', $token)) return null;
        $m = $this->db->queryOne("SELECT * FROM monitors WHERE share_token = ?", [$token]);
        if (!$m) return null;
        $row = $this->publicRow($m);
        return ['name' => $row['name'], 'lang' => $row['lang'], 'url' => $row['url'], 'domain' => $row['domain'], 'frequency' => $row['frequency'], 'nextRunAt' => $row['isActive'] ? $row['nextRunAt'] : null]
            + $this->detail($m, false);
    }

    /**
     * @param array $in name, url (ya validada), lang, frequency, emails[], notify, dropPoints, isActive
     */
    public function save(array $in, ?int $id = null): array {
        $url = (string) $in['url'];
        $domain = Project::domainFromUrl($url);
        $emails = array_values(array_unique(array_filter(array_map(
            fn($e) => is_string($e) ? trim($e) : '', (array) ($in['emails'] ?? [])
        ), fn($e) => LeadCapture::validEmail($e))));
        $fields = [
            'name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 255) ?: $domain,
            'url' => $url,
            'domain' => $domain,
            'lang' => in_array($in['lang'] ?? '', Translator::supported(), true) ? $in['lang'] : Translator::getLang(),
            'frequency' => in_array($in['frequency'] ?? '', self::FREQUENCIES, true) ? $in['frequency'] : 'weekly',
            'emails' => json_encode(array_slice($emails, 0, self::MAX_EMAILS)),
            'notify' => in_array($in['notify'] ?? '', self::NOTIFY, true) ? $in['notify'] : 'changes',
            'drop_points' => max(1, min(50, (int) ($in['dropPoints'] ?? 5))),
            'is_active' => $this->db->bool($in['isActive'] ?? true),
        ];
        if ($id === null) {
            $fields += ['next_run_at' => date('Y-m-d H:i:s'), 'created_at' => date('Y-m-d H:i:s')];
            $cols = array_keys($fields);
            $this->db->execute(
                'INSERT INTO monitors (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')',
                array_values($fields)
            );
            $id = (int) $this->db->lastInsertId();
        } else {
            $old = $this->db->queryOne("SELECT url, frequency, next_run_at FROM monitors WHERE id = ?", [$id]);
            if (!$old) throw new InvalidArgumentException('monitor');
            if ($old['frequency'] !== $fields['frequency']) $fields['next_run_at'] = $this->nextRun($fields['frequency']);
            $this->db->execute(
                'UPDATE monitors SET ' . implode(', ', array_map(fn($c) => "$c = ?", array_keys($fields))) . ' WHERE id = ?',
                [...array_values($fields), $id]
            );
            // Otra dirección es otro sitio: compararlo con el anterior no dice nada.
            if ($old['url'] !== $url) {
                $this->db->execute("DELETE FROM monitor_runs WHERE monitor_id = ?", [$id]);
                $this->db->execute("UPDATE monitors SET baseline_run_id = NULL, next_run_at = ? WHERE id = ?", [date('Y-m-d H:i:s'), $id]);
            }
        }
        return $this->get($id) ?? [];
    }

    public function delete(int $id): void {
        $this->db->execute("UPDATE audits SET monitor_id = NULL WHERE monitor_id = ?", [$id]);
        $this->db->execute("DELETE FROM monitors WHERE id = ?", [$id]);
    }

    public function share(int $id, bool $enable): ?array {
        $m = $this->db->queryOne("SELECT share_token FROM monitors WHERE id = ?", [$id]);
        if (!$m) return null;
        $token = $enable ? ($m['share_token'] ?: bin2hex(random_bytes(20))) : null;
        $this->db->execute("UPDATE monitors SET share_token = ? WHERE id = ?", [$token, $id]);
        return $this->get($id);
    }

    /** Desde qué revisión se cuenta el "antes" (por defecto, la primera). */
    public function setBaseline(int $id, int $runId): ?array {
        $ok = $this->db->queryOne("SELECT id FROM monitor_runs WHERE id = ? AND monitor_id = ? AND status = 'done'", [$runId, $id]);
        if (!$ok) return null;
        $this->db->execute("UPDATE monitors SET baseline_run_id = ? WHERE id = ?", [$runId, $id]);
        return $this->get($id);
    }

    /** Primera revisión de un sitio recién añadido, sin esperar al cron. */
    public function start(int $id): ?array {
        $m = $this->db->queryOne("SELECT frequency FROM monitors WHERE id = ?", [$id]);
        if (!$m) return null;
        $this->db->execute("UPDATE monitors SET next_run_at = ? WHERE id = ?", [$this->nextRun($m['frequency']), $id]);
        return $this->runNow($id);
    }

    public function runNow(int $id): ?array {
        $m = $this->db->queryOne("SELECT * FROM monitors WHERE id = ?", [$id]);
        if (!$m) return null;
        $this->enqueue($m);
        QueueManager::kickDrain();
        return $this->get($id);
    }

    // ─── Cron ──────────────────────────────────────────────────────

    /** Pone en la cola los sitios a los que les toca. */
    public function enqueueDue(int $max = 5): int {
        $now = date('Y-m-d H:i:s');
        $rows = $this->db->query(
            "SELECT * FROM monitors WHERE is_active = 1 AND next_run_at <= ? ORDER BY next_run_at LIMIT " . max(1, $max), [$now]
        );
        $n = 0;
        foreach ($rows as $m) {
            // Adelantar la fecha es el reclamo: dos cron a la vez no repiten.
            $claimed = $this->db->execute(
                "UPDATE monitors SET next_run_at = ? WHERE id = ? AND next_run_at = ?",
                [$this->nextRun($m['frequency'], $m['next_run_at']), $m['id'], $m['next_run_at']]
            );
            if ($claimed && $this->enqueue($m)) $n++;
        }
        return $n;
    }

    private function enqueue(array $m): bool {
        $busy = $this->db->queryOne("SELECT id FROM monitor_runs WHERE monitor_id = ? AND status = 'queued'", [$m['id']]);
        if ($busy) return false;
        $auditId = AuditOrchestrator::generateUuid();
        $this->db->execute(
            "INSERT INTO monitor_runs (monitor_id, audit_id, status, created_at) VALUES (?, ?, 'queued', ?)",
            [$m['id'], $auditId, date('Y-m-d H:i:s')]
        );
        QueueManager::enqueue($auditId, $m['url'], ['lang' => $m['lang'], 'monitorId' => (int) $m['id'], 'origin' => 'monitor'], 'monitor');
        return true;
    }

    /** Recoge los análisis terminados, compara y avisa. */
    public function collect(): int {
        $n = 0;
        foreach ($this->db->query("SELECT * FROM monitor_runs WHERE status = 'queued' ORDER BY id LIMIT 50") as $run) {
            $audit = $this->db->queryOne("SELECT id, result_json FROM audits WHERE id = ?", [$run['audit_id']]);
            $result = $audit ? JsonStore::decode($audit['result_json']) : null;
            if (is_array($result)) {
                $this->finish($run, Scoring::finalize($result));
                $n++;
                continue;
            }
            $job = $this->db->queryOne("SELECT status, error_message FROM audit_jobs WHERE audit_id = ?", [$run['audit_id']]);
            $lost = strtotime($run['created_at']) < time() - self::LOST_SECONDS;
            if (($job['status'] ?? '') === 'failed' || $lost || !$job) {
                $this->fail($run, (string) ($job['error_message'] ?? '') ?: '@admin_api.monitor.lost');
                $n++;
            }
        }
        return $n;
    }

    private function finish(array $run, array $result): void {
        $m = $this->db->queryOne("SELECT * FROM monitors WHERE id = ?", [$run['monitor_id']]);
        if (!$m) return;
        $after = AuditDiff::snapshot($result);
        $prev = $this->db->queryOne(
            "SELECT snapshot FROM monitor_runs WHERE monitor_id = ? AND status = 'done' AND id < ? ORDER BY id DESC LIMIT 1", [$m['id'], $run['id']]
        );
        $before = $prev ? JsonStore::decode($prev['snapshot']) : null;
        $changes = $before ? AuditDiff::between($before, $after) : null;

        $claimed = $this->db->execute(
            "UPDATE monitor_runs SET status = 'done', score = ?, level = ?, snapshot = ?, changes = ?, finished_at = ? WHERE id = ? AND status = 'queued'",
            [$after['score'], $after['level'], JsonStore::encode($after), $changes ? JsonStore::encode($changes) : null, date('Y-m-d H:i:s'), $run['id']]
        );
        if ($claimed < 1) return;
        $this->prune((int) $m['id']);

        $alert = $changes !== null && self::isAlert($changes, (int) $m['drop_points']);
        if ($m['notify'] === 'always' || $alert) $this->notify($m, $after, $changes, $alert);
    }

    /**
     * ¿Hay algo que avisar? Un problema crítico nuevo, siempre. Las advertencias
     * van y vienen (la velocidad cambia cada día): solo si bajan la nota.
     */
    public static function isAlert(array $c, int $dropPoints): bool {
        if (in_array('critical', array_column([...$c['appeared'], ...$c['worsened']], 'level'), true)) return true;
        return $c['comparable'] && $c['scoreBefore'] - $c['scoreAfter'] >= $dropPoints;
    }

    private function fail(array $run, string $error): void {
        $claimed = $this->db->execute(
            "UPDATE monitor_runs SET status = 'failed', error = ?, finished_at = ? WHERE id = ? AND status = 'queued'",
            [mb_substr($error, 0, 500), date('Y-m-d H:i:s'), $run['id']]
        );
        $m = $claimed ? $this->db->queryOne("SELECT * FROM monitors WHERE id = ?", [$run['monitor_id']]) : null;
        if (!$m) return;
        ReportSummary::inLang($m['lang'], function () use ($m, $error) {
            $vars = ['name' => $m['name'], 'url' => $m['url'], 'domain' => $m['domain'], 'reason' => QueueManager::errorText($error), 'company' => ReportSummary::companyName()];
            $this->mail($m, Translator::t('email.monitor_failed.subject', $vars), Translator::t('email.monitor_failed.body', $vars));
        });
    }

    private function notify(array $m, array $after, ?array $c, bool $alert): void {
        ReportSummary::inLang($m['lang'], function () use ($m, $after, $c, $alert) {
            $section = function (string $key, array $items): string {
                if (!$items) return '';
                $lines = array_map(fn($i) => '• ' . $i['name'] . ($i['value'] !== '' ? " — {$i['value']}" : ''), array_slice($items, 0, 10));
                if (count($items) > 10) $lines[] = Translator::t('email.monitor.more', ['count' => count($items) - 10]);
                return Translator::t("email.monitor.$key") . "\n" . implode("\n", $lines) . "\n";
            };
            $diff = $c ? $c['scoreAfter'] - $c['scoreBefore'] : 0;
            $link = $m['share_token'] ? ReportSummary::link("progress/{$m['share_token']}") : ReportSummary::link("admin/monitoring/{$m['id']}");
            $vars = [
                'name' => $m['name'], 'domain' => $m['domain'], 'score' => $after['score'],
                'level' => Translator::t("email.level.{$after['level']}"),
                'change' => $c === null ? Translator::t('email.monitor.first')
                    : ($diff === 0 ? Translator::t('email.monitor.same') : Translator::t($diff > 0 ? 'email.monitor.up' : 'email.monitor.down', ['points' => abs($diff), 'before' => $c['scoreBefore']])),
                'appeared' => $c ? $section('appeared', [...$c['appeared'], ...$c['worsened']]) : '',
                'resolved' => $c ? $section('resolved', $c['resolved']) : '',
                'link' => $link === null ? '' : Translator::t('email.monitor.link', ['link' => $link]),
                'company' => ReportSummary::companyName(),
            ];
            $this->mail($m, Translator::t($alert ? 'email.monitor.subject_alert' : 'email.monitor.subject', $vars), Translator::t('email.monitor.body', $vars));
        });
        if ($alert && LeadNotifier::webhookUrl() !== '') {
            Outbox::webhook(LeadNotifier::webhookUrl(), 'monitor.alert', [
                'monitor' => ['id' => (int) $m['id'], 'name' => $m['name'], 'url' => $m['url'], 'domain' => $m['domain']],
                'scoreBefore' => $c['scoreBefore'], 'scoreAfter' => $c['scoreAfter'],
                'newProblems' => array_column([...$c['appeared'], ...$c['worsened']], 'name'),
                'resolved' => array_column($c['resolved'], 'name'),
            ]);
        }
    }

    private function mail(array $m, string $subject, string $body): void {
        $emails = json_decode((string) $m['emails'], true) ?: array_filter([(string) ReportSummary::setting('lead_notification_email', '')]);
        foreach ($emails as $to) Outbox::email((string) $to, $subject, LeadNotifier::tidy($body));
    }

    /** Conserva la primera (el "antes") y las últimas revisiones. */
    private function prune(int $monitorId): void {
        $rows = $this->db->query("SELECT id, audit_id FROM monitor_runs WHERE monitor_id = ? ORDER BY id DESC", [$monitorId]);
        $ids = array_column($rows, 'id');
        $baseline = $this->db->scalar("SELECT baseline_run_id FROM monitors WHERE id = ?", [$monitorId]);
        $keep = [end($ids), $baseline];
        foreach (array_slice($ids, self::KEEP_RUNS) as $id) {
            if (!in_array($id, $keep, false)) $this->db->execute("DELETE FROM monitor_runs WHERE id = ?", [$id]);
        }
        $old = array_column(array_slice($rows, self::KEEP_REPORTS), 'audit_id');
        if ($old) {
            $in = implode(',', array_fill(0, count($old), '?'));
            AuditData::delete($this->db, array_column($this->db->query(
                "SELECT id FROM audits WHERE id IN ($in) AND is_pinned = 0 AND NOT EXISTS (SELECT 1 FROM proposals p WHERE p.audit_id = audits.id)", $old
            ), 'id'));
        }
    }

    // ─── Forma de los datos ────────────────────────────────────────

    /** Siguiente revisión, a la misma hora; si se acumuló retraso, desde hoy. */
    private function nextRun(string $frequency, ?string $from = null): string {
        $step = $frequency === 'monthly' ? '+1 month' : '+7 days';
        $next = strtotime($step, $from ? (strtotime($from) ?: time()) : time());
        if ($next <= time()) $next = strtotime($step);
        return date('Y-m-d H:i:s', $next);
    }

    private function publicRow(array $m): array {
        $last = $this->db->query(
            "SELECT id, status, score, level, error, finished_at, created_at FROM monitor_runs WHERE monitor_id = ? ORDER BY id DESC LIMIT 1", [$m['id']]
        )[0] ?? null;
        $scores = array_reverse($this->db->query(
            "SELECT score FROM monitor_runs WHERE monitor_id = ? AND status = 'done' ORDER BY id DESC LIMIT 12", [$m['id']]
        ));
        return [
            'id' => (int) $m['id'], 'name' => $m['name'], 'url' => $m['url'], 'domain' => $m['domain'],
            'lang' => $m['lang'], 'frequency' => $m['frequency'],
            'emails' => json_decode((string) $m['emails'], true) ?: [],
            'notify' => $m['notify'], 'dropPoints' => (int) $m['drop_points'],
            'isActive' => (int) $m['is_active'] === 1, 'shareToken' => $m['share_token'],
            'nextRunAt' => $m['next_run_at'], 'createdAt' => $m['created_at'],
            'lastRun' => $last ? [
                'id' => (int) $last['id'], 'status' => $last['status'],
                'score' => $last['score'] === null ? null : (int) $last['score'], 'level' => $last['level'],
                'error' => $last['error'] === null ? null : QueueManager::errorText($last['error']), 'at' => $last['finished_at'] ?: $last['created_at'],
            ] : null,
            'scores' => array_map(fn($r) => (int) $r['score'], $scores),
        ];
    }

    private function detail(array $m, bool $internal = true): array {
        $runs = $this->db->query(
            "SELECT r.id, a.id AS audit_id, r.status, r.score, r.level, r.error, r.changes, r.finished_at, r.created_at
             FROM monitor_runs r LEFT JOIN audits a ON a.id = r.audit_id WHERE r.monitor_id = ? ORDER BY r.id DESC", [$m['id']]
        );
        $done = array_values(array_filter($runs, fn($r) => $r['status'] === 'done'));
        $first = end($done) ?: null;
        $baseId = (int) ($m['baseline_run_id'] ?: ($first['id'] ?? 0));
        $latestId = (int) ($done[0]['id'] ?? 0);
        $snap = function (int $id): ?array {
            return JsonStore::decode((string) $this->db->scalar("SELECT snapshot FROM monitor_runs WHERE id = ?", [$id]));
        };
        $progress = null;
        if ($baseId && $latestId && $baseId !== $latestId) {
            $a = $snap($baseId);
            $b = $snap($latestId);
            if ($a && $b) $progress = AuditDiff::between($a, $b);
        } elseif ($latestId && ($only = $snap($latestId))) {
            $progress = ['first' => true] + AuditDiff::between($only, $only);
        }
        $out = [];
        foreach ($internal ? $runs : $done as $r) {
            $c = $r['changes'] ? JsonStore::decode($r['changes']) : null;
            $row = [
                'id' => (int) $r['id'], 'status' => $r['status'],
                'score' => $r['score'] === null ? null : (int) $r['score'], 'level' => $r['level'],
                'at' => $r['finished_at'] ?: $r['created_at'],
                'resolved' => $c ? array_column($c['resolved'], 'name') : [],
                'appeared' => $c ? array_column([...$c['appeared'], ...$c['worsened']], 'name') : [],
            ];
            if ($internal) $row += ['auditId' => $r['audit_id'], 'error' => $r['error'] === null ? null : QueueManager::errorText($r['error'])];
            $out[] = $row;
        }
        return ['runs' => $out, 'baselineRunId' => $baseId ?: null, 'progress' => $progress];
    }
}
