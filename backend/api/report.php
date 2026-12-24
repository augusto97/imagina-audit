<?php
/**
 * GET /api/report.php?id=UUID — página de un informe con su vista previa.
 *
 * WhatsApp, LinkedIn y compañía no ejecutan JavaScript: del enlace normal solo
 * ven el título genérico de la app. Esta página lleva el título, la nota y la
 * imagen del informe.
 *
 *   - En Apache, el .htaccess la usa para servir /results/{id} directamente.
 *   - En nginx (que no lee .htaccess) se comparte esta dirección y al abrirla
 *     lleva al informe.
 */
require_once __DIR__ . '/bootstrap.php';

$id = strtolower((string) ($_GET['id'] ?? ''));
if (!preg_match('/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $id)) $id = '';

$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
$isPretty = (bool) preg_match('#/results/[0-9a-f-]{36}/?$#i', $path);

$meta = null;
try {
    if ($id !== '' && ($r = ReportSummary::load($id))) {
        $base = rtrim(QueueManager::appBaseUrl(), '/');
        $meta = ReportSummary::inLang($r['lang'], fn() => [
            'lang' => $r['lang'],
            'title' => Translator::t('email.share.title', ['domain' => $r['domain'], 'score' => $r['score']]),
            'description' => $r['top']
                ? Translator::t('email.share.description', ['list' => implode(', ', ReportSummary::topNames($r, 3))])
                : Translator::t('email.share.description_ok'),
            'url' => "$base/results/$id",
            'image' => "$base/api/report-image.php?id=$id",
            'site' => ReportSummary::companyName(),
        ]);
    }
} catch (Throwable $e) {
    Logger::warning('report.php: ' . $e->getMessage());
}

$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tags = '';
if ($meta) {
    $tags = '<title>' . $h($meta['title']) . '</title>'
        . '<meta name="description" content="' . $h($meta['description']) . '">'
        . '<meta property="og:type" content="website"><meta property="og:site_name" content="' . $h($meta['site']) . '">'
        . '<meta property="og:title" content="' . $h($meta['title']) . '"><meta property="og:description" content="' . $h($meta['description']) . '">'
        . '<meta property="og:url" content="' . $h($meta['url']) . '"><meta property="og:image" content="' . $h($meta['image']) . '">'
        . '<meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">'
        . '<meta name="twitter:card" content="summary_large_image">';
}

// La política de las respuestas JSON prohíbe todo recurso: aquí se sirve la app
// entera y el navegador bloquearía sus propios scripts.
header_remove('Content-Security-Policy');
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex'); // el informe de un cliente no es para Google
header('Cache-Control: no-cache');
header('X-Report-Page: 1');      // el botón de compartir comprueba si /results/ llega aquí

$index = dirname(__DIR__) . '/index.html';
if ($isPretty && is_file($index)) {
    $html = (string) file_get_contents($index);
    // Un id que no existe: la propia app explica que no lo encuentra.
    if ($tags !== '') $html = preg_replace('#<title>.*?</title>#s', str_replace(['\\', '$'], ['\\\\', '\\$'], $tags), $html, 1) ?? $html;
    echo $html;
    exit;
}

$to = $id === '' ? '../' : "../results/$id";
echo '<!doctype html><html lang="' . $h($meta['lang'] ?? 'es') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
    . ($tags ?: '<title>Imagina Audit</title>')
    . '<meta http-equiv="refresh" content="0;url=' . $h($to) . '"></head><body>'
    . '<p style="font:16px system-ui;padding:2rem"><a href="' . $h($to) . '">' . $h($meta['title'] ?? 'Imagina Audit') . '</a></p></body></html>';
