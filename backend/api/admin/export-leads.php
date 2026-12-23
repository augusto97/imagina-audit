<?php
/**
 * GET /api/admin/export-leads.php — Exporta leads a CSV
 */
require_once dirname(__DIR__) . '/bootstrap.php';
Auth::requireAuth();
// La descarga puede durar: que no bloquee el resto del panel.
session_write_close();
@set_time_limit(0);

$filter = $_GET['filter'] ?? 'all';
$search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';

$where = 'monitor_id IS NULL';
$params = [];

switch ($filter) {
    case 'with_contact':
        $where .= " AND ((lead_email IS NOT NULL AND lead_email != '') OR (lead_whatsapp IS NOT NULL AND lead_whatsapp != ''))";
        break;
    case 'critical':
        $where .= " AND global_level = 'critical'";
        break;
    case 'warning':
        $where .= " AND global_level = 'warning'";
        break;
    case 'this_week':
        $where .= " AND created_at >= ?";
        $params[] = Database::getInstance()->nowMinus(7 * 86400);
        break;
    case 'this_month':
        $where .= " AND created_at >= ?";
        $params[] = Database::getInstance()->nowMinus(30 * 86400);
        break;
}

if ($search !== '') {
    $where .= " AND (domain LIKE ? OR lead_name LIKE ? OR lead_email LIKE ? OR lead_company LIKE ?)";
    $params = array_merge($params, array_fill(0, 4, "%$search%"));
}

/**
 * Excel y Sheets ejecutan como fórmula una celda que empieza por = + - @ (o por
 * tabulador). El nombre lo escribe cualquiera desde la web pública: se antepone
 * un apóstrofo. Los teléfonos (+57 300…) se dejan igual, no pueden hacer daño.
 */
function csvCell(mixed $value): string {
    $value = (string) $value;
    if (!preg_match('/^\s*[=+\-@]|^[\t\r\n]/', $value)) return $value;
    return preg_match('/^\+?[\d\s().-]{5,}$/', $value) ? $value : "'" . $value;
}

try {
    $db = Database::getInstance();
    ScoreSync::tick(10000);
    // Por tandas y siguiendo el orden: sin tope de filas, sin cargarlo todo en
    // memoria y sin saltarse nada si entra un lead durante la descarga.
    $page = fn(array $cursor) => $db->query(
        "SELECT id, created_at, url, domain, lead_name, lead_email, lead_whatsapp, lead_company, global_score, global_level, is_wordpress
         FROM audits WHERE $where" . ($cursor ? ' AND (created_at < ? OR (created_at = ? AND id < ?))' : '') . "
         ORDER BY created_at DESC, id DESC LIMIT 1000",
        [...$params, ...$cursor]
    );
    $rows = $page([]); // antes de las cabeceras: si la consulta falla se responde el error

    $filename = 'imagina-audit-leads-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"$filename\"");
    header('Cache-Control: no-store');

    // BOM UTF-8 para Excel
    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');
    $write = fn(array $cells) => fputcsv($out, array_map('csvCell', $cells), ',', '"', '');
    $write(array_map(fn($c) => Translator::t("admin_api.export.$c"), ['date', 'url', 'domain', 'name', 'email', 'whatsapp', 'company', 'score', 'level', 'wordpress']));

    while ($rows) {
        foreach ($rows as $row) {
            $write([
                $row['created_at'], $row['url'], $row['domain'],
                $row['lead_name'], $row['lead_email'], $row['lead_whatsapp'], $row['lead_company'],
                $row['global_score'], Translator::t('email.level.' . ($row['global_level'] ?: 'unknown')),
                Translator::t($row['is_wordpress'] ? 'admin_api.export.yes' : 'admin_api.export.no'),
            ]);
        }
        flush();
        if (count($rows) < 1000 || connection_aborted()) break;
        $last = end($rows);
        $rows = $page([$last['created_at'], $last['created_at'], $last['id']]);
    }
    fclose($out);
    exit;
} catch (Throwable $e) {
    Logger::error('Error exportando CSV: ' . $e->getMessage());
    if (headers_sent()) exit; // a medias: no mezclar el error con el archivo
    Response::error(Translator::t('admin_api.export_leads.error'), 500);
}
