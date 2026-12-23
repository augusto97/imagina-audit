<?php
/** GET /api/report-image.php?id=UUID — imagen para la vista previa del enlace de un informe. */
require_once __DIR__ . '/bootstrap.php';

$id = (string) ($_GET['id'] ?? '');
try {
    $report = preg_match('/^[0-9a-f-]{36}$/i', $id) ? ReportSummary::load($id) : null;
    if ($report && ShareImage::available()) {
        $file = dirname(__DIR__) . '/cache/og-' . sha1(json_encode([
            $id, $report['score'], $report['level'], $report['issues'], $report['lang'],
            ReportSummary::companyName(), ReportSummary::setting('brand_primary_color'),
        ])) . '.png';
        $png = is_file($file) ? (string) file_get_contents($file) : '';
        if ($png === '') {
            $png = ReportSummary::inLang($report['lang'], fn() => ShareImage::report($report));
            @file_put_contents($file, $png, LOCK_EX);
        }
        header('Content-Type: image/png');
        header('Content-Length: ' . strlen($png));
        header('Cache-Control: public, max-age=86400');
        header('X-Robots-Tag: noindex');
        echo $png;
        exit;
    }
} catch (Throwable $e) {
    Logger::warning('report-image: ' . $e->getMessage());
}
// Sin GD o sin informe: la imagen que el admin puso para la portada.
$fallback = (string) ReportSummary::setting('home_seo_og_image', '');
if (preg_match('#^(https?://|/)#', $fallback)) {
    header("Location: $fallback", true, 302);
    exit;
}
http_response_code(404);
