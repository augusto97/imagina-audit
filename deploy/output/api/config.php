<?php
/**
 * GET /api/config — Configuración pública (branding, textos, planes)
 * Este endpoint NO requiere autenticación.
 *
 * Con ?lang=xx los textos llegan en ese idioma: los que escribió el admin para
 * él y, en lo demás, los de la app (ver PublicTexts).
 */
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    Response::error(Translator::t('api.common.method_not_allowed'), 405);
}

Translator::setLang(is_string($_GET['lang'] ?? null) ? $_GET['lang'] : null);

$defaults = require dirname(__DIR__) . '/config/defaults.php';

// Intentar cargar configuraciones desde la BD
$settings = [];
try {
    $db = Database::getInstance();
    $rows = $db->query("SELECT `key`, value FROM settings");
    foreach ($rows as $row) {
        $settings[$row['key']] = $row['value'];
    }
} catch (Throwable $e) {
    // Usar valores por defecto si no hay BD
}

$texts = PublicTexts::all();

/** Lee un booleano de settings (DB guarda '1'/'0'); si no existe, el default PHP. */
$boolSetting = function (string $dbKey, bool $default) use ($settings): bool {
    if (!isset($settings[$dbKey])) return $default;
    return $settings[$dbKey] === '1' || $settings[$dbKey] === 'true';
};

$config = [
    'companyName' => $settings['company_name'] ?? $defaults['company_name'],
    'companyUrl' => $settings['company_url'] ?? $defaults['company_url'],
    'companyWhatsapp' => $settings['company_whatsapp'] ?? $defaults['company_whatsapp'],
    'companyEmail' => $settings['company_email'] ?? $defaults['company_email'],
    'companyPlansUrl' => $settings['company_plans_url'] ?? $defaults['company_plans_url'],
    'logoUrl' => $settings['logo_url'] ?? $defaults['logo_url'],
    'logoCollapsedUrl' => $settings['logo_collapsed_url'] ?? $defaults['logo_collapsed_url'],
    'faviconUrl' => $settings['favicon_url'] ?? $defaults['favicon_url'],
    'brandPrimaryColor' => $settings['brand_primary_color'] ?? $defaults['brand_primary_color'],
    'ctaTitle' => $texts['cta_title'],
    'ctaDescription' => $texts['cta_description'],
    'ctaButtonWhatsappText' => $texts['cta_button_whatsapp_text'],
    'ctaButtonPlansText' => $texts['cta_button_plans_text'],
    'plans' => isset($settings['plans']) ? json_decode($settings['plans'], true) : $defaults['plans'],
    'salesMessages' => array_combine(
        $areas = ['wordpress', 'security', 'performance', 'seo', 'mobile', 'infrastructure', 'conversion', 'page_health', 'backups'],
        array_map(fn($id) => $texts["sales_$id"], $areas)
    ),
    'home' => [
        'seoTitle'        => $texts['home_seo_title'],
        'seoDescription'  => $texts['home_seo_description'],
        'seoOgImage'      => $settings['home_seo_og_image']     ?? $defaults['home_seo_og_image'],
        'heroHeadline'    => $texts['home_hero_headline'],
        'heroSubheadline' => $texts['home_hero_subheadline'],
        'formButtonText'  => $texts['home_form_button_text'],
        'formMicrocopy'   => $texts['home_form_microcopy'],
        'featuresTitle'   => $texts['home_features_title'],
        'trustText'       => $texts['home_trust_text'],
    ],
    'form' => [
        'placeholderUrl'      => $texts['form_placeholder_url'],
        'placeholderName'     => $texts['form_placeholder_name'],
        'placeholderEmail'    => $texts['form_placeholder_email'],
        'placeholderWhatsapp' => $texts['form_placeholder_whatsapp'],
    ],
    'leadCapture' => [
        'mode' => $settings['lead_capture_mode'] ?? $defaults['lead_capture_mode'],
        'requireEmail'    => $boolSetting('lead_gate_require_email',    $defaults['lead_gate_require_email']),
        'requireName'     => $boolSetting('lead_gate_require_name',     $defaults['lead_gate_require_name']),
        'requireWhatsapp' => $boolSetting('lead_gate_require_whatsapp', $defaults['lead_gate_require_whatsapp']),
    ],
    'header' => [
        'compareText'  => $texts['header_compare_text'],
        'externalText' => $texts['header_external_text'],
        'externalUrl'  => $settings['header_external_url']  ?? $defaults['header_external_url'],
    ],
    'footer' => [
        'tagline'         => $texts['footer_tagline'],
        'experienceText'  => $texts['footer_experience_text'],
        'privacyUrl'      => $settings['footer_privacy_url']      ?? $defaults['footer_privacy_url'],
        'privacyText'     => $texts['footer_privacy_text'],
    ],
];

Response::success($config);
