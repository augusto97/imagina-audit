<?php
/**
 * Propuesta comercial a partir de un informe: qué se encontró, cómo se resuelve
 * y cuánto cuesta. El admin edita un borrador ya armado y lo comparte por
 * enlace o en PDF.
 *
 * Los datos quedan copiados en la propuesta: si después cambian los precios o
 * se repite el análisis, lo que recibió el cliente no cambia.
 */
final class Proposal {

    public const PERIODS = ['month', 'year', 'once'];
    private const MAX_ITEMS = 40;
    private const MAX_LINES = 15;

    private Database $db;

    public function __construct(?Database $db = null) {
        $this->db = $db ?? Database::getInstance();
    }

    public function get(string $auditId): ?array {
        $row = $this->db->queryOne("SELECT * FROM proposals WHERE audit_id = ?", [$auditId]);
        return $row ? $this->publicRow($row) : null;
    }

    public function getShared(string $token): ?array {
        if (!preg_match('/^[0-9a-f]{40}$/', $token)) return null;
        $row = $this->db->queryOne("SELECT * FROM proposals WHERE token = ?", [$token]);
        if (!$row) return null;
        $p = $this->publicRow($row);
        return ['domain' => $p['domain'], 'updatedAt' => $p['updatedAt'], 'data' => $p['data']];
    }

    /** Borrador con los datos del informe, listo para retocar. */
    public function draft(string $auditId): ?array {
        $r = ReportSummary::load($auditId);
        if (!$r) return null;
        return ReportSummary::inLang($r['lang'], function () use ($r) {
            $plans = (array) (Scoring::config()['plans'] ?? []);
            $names = array_column($plans, 'name');
            $solutions = $r['result']['solutionMap'] ?? [];
            // El plan que cubre todo lo encontrado: el más completo de los necesarios.
            $needed = array_keys(array_intersect($names, array_column($solutions, 'includedInPlan')));
            $plan = $plans[$needed ? max($needed) : 0] ?? null;
            $price = $plan ? self::number($plan['price'] ?? null) : null;

            return self::clean([
                'lang' => $r['lang'],
                'client' => $r['lead']['leadCompany'] ?: $r['lead']['leadName'],
                'title' => Translator::t('email.proposal.title', ['domain' => $r['domain']]),
                'intro' => Translator::t('email.proposal.intro', ['domain' => $r['domain'], 'score' => $r['score'], 'count' => count($solutions)]),
                'url' => $r['url'],
                'score' => $r['score'],
                'level' => $r['level'],
                'issues' => $r['issues'],
                'modules' => array_values(array_filter(array_map(
                    fn($m) => ($m['score'] ?? null) === null ? null : ['id' => $m['id'], 'name' => $m['name'], 'score' => $m['score'], 'level' => $m['level']],
                    array_filter($r['result']['modules'] ?? [], fn($m) => !in_array($m['id'], Scoring::INTERNAL_MODULES, true))
                ))),
                'items' => self::items($solutions),
                'currency' => $plan['currency'] ?? 'USD',
                'lines' => $plan ? [['concept' => Translator::t('email.proposal.plan', ['plan' => $plan['name']]), 'detail' => '', 'price' => $price, 'period' => 'month']] : [],
                'validUntil' => date('Y-m-d', time() + 15 * 86400),
                'terms' => $this->lastTerms($r['lang']),
            ]);
        });
    }

    /** Los problemas que se resuelven con el mismo trabajo van en un solo punto. */
    private static function items(array $solutions): array {
        $items = [];
        foreach ($solutions as $s) {
            $name = (string) ($s['name'] ?? $s['problem']);
            if (isset($items[$s['solution']])) $items[$s['solution']]['name'] .= " · $name";
            else $items[$s['solution']] = ['name' => $name, 'solution' => $s['solution'], 'level' => $s['level']];
        }
        return array_slice(array_values($items), 0, 12);
    }

    /** Las condiciones casi nunca cambian: se copian de la última propuesta en ese idioma. */
    private function lastTerms(string $lang): string {
        foreach ($this->db->query("SELECT data FROM proposals ORDER BY updated_at DESC LIMIT 5") as $row) {
            $data = JsonStore::decode($row['data']) ?? [];
            if (($data['lang'] ?? '') === $lang) return (string) ($data['terms'] ?? '');
        }
        return '';
    }

    public function save(string $auditId, array $data): ?array {
        $audit = $this->db->queryOne("SELECT domain FROM audits WHERE id = ?", [$auditId]);
        if (!$audit) return null;
        // La nota y las áreas salen del informe, no del navegador.
        $base = $this->get($auditId)['data'] ?? $this->draft($auditId);
        foreach (['lang', 'url', 'score', 'level', 'issues', 'modules'] as $k) $data[$k] = $base[$k] ?? null;
        $now = date('Y-m-d H:i:s');
        $this->db->upsert('proposals', [
            'audit_id' => $auditId, 'domain' => $audit['domain'], 'data' => JsonStore::encode(self::clean($data)),
            'created_at' => $now, 'updated_at' => $now,
        ], ['audit_id'], ['data', 'updated_at']);
        return $this->get($auditId);
    }

    public function share(string $auditId, bool $enable): ?array {
        $row = $this->db->queryOne("SELECT token FROM proposals WHERE audit_id = ?", [$auditId]);
        if (!$row) return null;
        $this->db->execute("UPDATE proposals SET token = ? WHERE audit_id = ?", [$enable ? ($row['token'] ?: bin2hex(random_bytes(20))) : null, $auditId]);
        return $this->get($auditId);
    }

    public function delete(string $auditId): void {
        $this->db->execute("DELETE FROM proposals WHERE audit_id = ?", [$auditId]);
    }

    private function publicRow(array $row): array {
        $data = self::clean(JsonStore::decode($row['data']) ?? []);
        return [
            'auditId' => $row['audit_id'], 'domain' => $row['domain'], 'token' => $row['token'],
            'updatedAt' => $row['updated_at'], 'data' => $data + ['totals' => self::totals($data['lines'])],
        ];
    }

    /** Suma por periodo. Una línea sin precio ("a convenir") no suma cero: se marca. */
    public static function totals(array $lines): array {
        $out = [];
        foreach (self::PERIODS as $period) {
            $of = array_filter($lines, fn($l) => $l['period'] === $period);
            if (!$of) continue;
            $out[] = [
                'period' => $period,
                'total' => round(array_sum(array_column($of, 'price')), 2),
                'open' => count(array_filter($of, fn($l) => $l['price'] === null)) > 0,
            ];
        }
        return $out;
    }

    /** Deja solo campos conocidos, con su tipo y su tamaño. */
    public static function clean(array $d): array {
        $text = fn($v, int $max) => trim(mb_substr(is_scalar($v) ? (string) $v : '', 0, $max));
        $lines = [];
        foreach (array_slice((array) ($d['lines'] ?? []), 0, self::MAX_LINES) as $l) {
            if (!is_array($l)) continue;
            $line = [
                'concept' => $text($l['concept'] ?? '', 200), 'detail' => $text($l['detail'] ?? '', 1000),
                'price' => self::number($l['price'] ?? null),
                'period' => in_array($l['period'] ?? '', self::PERIODS, true) ? $l['period'] : 'month',
            ];
            if ($line['concept'] !== '') $lines[] = $line;
        }
        $items = [];
        foreach (array_slice((array) ($d['items'] ?? []), 0, self::MAX_ITEMS) as $i) {
            if (!is_array($i)) continue;
            $item = ['name' => $text($i['name'] ?? '', 200), 'solution' => $text($i['solution'] ?? '', 1000), 'level' => $text($i['level'] ?? 'info', 16)];
            if ($item['name'] !== '') $items[] = $item;
        }
        $currency = strtoupper($text($d['currency'] ?? '', 3));
        return [
            'lang' => $text($d['lang'] ?? '', 8), 'client' => $text($d['client'] ?? '', 200),
            'title' => $text($d['title'] ?? '', 200), 'intro' => $text($d['intro'] ?? '', 3000),
            'url' => $text($d['url'] ?? '', 2048), 'score' => (int) ($d['score'] ?? 0), 'level' => $text($d['level'] ?? '', 16),
            'issues' => ['critical' => (int) ($d['issues']['critical'] ?? 0), 'warning' => (int) ($d['issues']['warning'] ?? 0)],
            'modules' => array_values(array_filter((array) ($d['modules'] ?? []), 'is_array')),
            'items' => $items, 'lines' => $lines,
            'currency' => preg_match('/^[A-Z]{3}$/', $currency) ? $currency : 'USD',
            'validUntil' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($d['validUntil'] ?? '')) ? $d['validUntil'] : null,
            'terms' => $text($d['terms'] ?? '', 4000),
        ];
    }

    /** "97", "1.200.000", "$ 97,50" → número; "Cotizar" → null. */
    public static function number(mixed $v): ?float {
        if (is_int($v) || is_float($v)) return round((float) $v, 2);
        $s = preg_replace('/[^\d.,\-]/', '', (string) $v);
        if (!preg_match('/\d/', $s)) return null;
        // El último separador es decimal solo si deja uno o dos dígitos detrás.
        $decimals = preg_match('/[.,](\d{1,2})$/', $s, $m) ? $m[1] : '';
        $int = preg_replace('/[.,]/', '', $decimals === '' ? $s : substr($s, 0, -strlen($m[0])));
        return round((float) ($int . ($decimals === '' ? '' : ".$decimals")), 2);
    }
}
