<?php
require_once dirname(__DIR__) . '/bootstrap.php';
Auth::requireAuth();

$db = Database::getInstance();

/**
 * Convierte un string de la DB a bool. SQLite guarda todo como string:
 * el toggle de retención viene como "1"/"0"/"true"/"false" según cómo
 * lo serialicen los distintos callers.
 */
function settingsParseBool(mixed $value, bool $default = false): bool {
    if ($value === null) return $default;
    $v = strtolower(trim((string) $value));
    if (in_array($v, ['1', 'true', 'yes', 'on'], true)) return true;
    if (in_array($v, ['0', 'false', 'no', 'off', ''], true)) return false;
    return $default;
}

/** Idioma de los textos que se editan; sin indicarlo, el del panel. */
function settingsTextsLang(mixed $lang): string {
    return in_array($lang, Translator::supported(), true) ? $lang : Translator::getLang();
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $defaults = require dirname(__DIR__, 2) . '/config/defaults.php';

        // Leer todas las settings de la DB
        $rows = $db->query("SELECT `key`, value FROM settings");
        $dbSettings = [];
        foreach ($rows as $row) {
            $dbSettings[$row['key']] = $row['value'];
        }

        // Los textos públicos se editan por idioma (?textsLang=xx).
        $textsLang = settingsTextsLang($_GET['textsLang'] ?? null);
        $texts = PublicTexts::all($textsLang);

        // Derivar la lista de módulos dinámicamente desde los defaults + DB.
        // Al agregar un nuevo módulo (weight_* en defaults.php) aparece
        // automáticamente en el admin sin tocar esta lista.
        $moduleIds = [];
        $seen = [];
        foreach (array_merge(array_keys($defaults), array_keys($dbSettings)) as $key) {
            if (str_starts_with($key, 'weight_')) {
                $id = substr($key, 7);
                if (!isset($seen[$id])) {
                    $moduleIds[] = $id;
                    $seen[$id] = true;
                }
            }
        }

        $weights = [];
        $salesMessages = [];
        foreach ($moduleIds as $id) {
            $weights[$id] = (float) ($dbSettings["weight_$id"] ?? $defaults["weight_$id"] ?? 0.1);
            $salesMessages[$id] = $texts["sales_$id"] ?? '';
        }

        $plans = isset($dbSettings['plans'])
            ? json_decode($dbSettings['plans'], true)
            : $defaults['plans'];

        $config = [
            'companyName' => $dbSettings['company_name'] ?? $defaults['company_name'],
            'companyUrl' => $dbSettings['company_url'] ?? $defaults['company_url'],
            'companyWhatsapp' => $dbSettings['company_whatsapp'] ?? $defaults['company_whatsapp'],
            'companyEmail' => $dbSettings['company_email'] ?? $defaults['company_email'],
            'companyPlansUrl' => $dbSettings['company_plans_url'] ?? $defaults['company_plans_url'],
            'logoUrl' => $dbSettings['logo_url'] ?? $defaults['logo_url'] ?? '',
            'logoCollapsedUrl' => $dbSettings['logo_collapsed_url'] ?? $defaults['logo_collapsed_url'] ?? '',
            'faviconUrl' => $dbSettings['favicon_url'] ?? $defaults['favicon_url'] ?? '',
            'brandPrimaryColor' => $dbSettings['brand_primary_color'] ?? $defaults['brand_primary_color'] ?? '#3B82F6',
            'homeSeoTitle' => $texts['home_seo_title'],
            'homeSeoDescription' => $texts['home_seo_description'],
            'homeSeoOgImage' => $dbSettings['home_seo_og_image'] ?? $defaults['home_seo_og_image'] ?? '',
            'homeHeroHeadline' => $texts['home_hero_headline'],
            'homeHeroSubheadline' => $texts['home_hero_subheadline'],
            'homeFormButtonText' => $texts['home_form_button_text'],
            'homeFormMicrocopy' => $texts['home_form_microcopy'],
            'homeFeaturesTitle' => $texts['home_features_title'],
            'homeTrustText' => $texts['home_trust_text'],

            // Placeholders del form público
            'formPlaceholderUrl'      => $texts['form_placeholder_url'],
            'formPlaceholderName'     => $texts['form_placeholder_name'],
            'formPlaceholderEmail'    => $texts['form_placeholder_email'],
            'formPlaceholderWhatsapp' => $texts['form_placeholder_whatsapp'],

            // Header y footer del sitio público
            'headerCompareText'    => $texts['header_compare_text'],
            'headerExternalText'   => $texts['header_external_text'],
            'headerExternalUrl'    => $dbSettings['header_external_url']    ?? $defaults['header_external_url'] ?? '',
            'footerTagline'        => $texts['footer_tagline'],
            'footerExperienceText' => $texts['footer_experience_text'],
            'footerPrivacyUrl'     => $dbSettings['footer_privacy_url']     ?? $defaults['footer_privacy_url'] ?? '',
            'footerPrivacyText'    => $texts['footer_privacy_text'],

            // Retención + cola (faltaban y por eso el toggle no persistía en la UI)
            'auditsRetentionEnabled'   => settingsParseBool($dbSettings['audits_retention_enabled'] ?? null, $defaults['audits_retention_enabled'] ?? false),
            'auditsRetentionMonths'    => (int) ($dbSettings['audits_retention_months'] ?? $defaults['audits_retention_months'] ?? 6),
            'auditMaxConcurrent'       => (int) ($dbSettings['audit_max_concurrent'] ?? $defaults['audit_max_concurrent'] ?? 3),
            'auditStaleSeconds'        => (int) ($dbSettings['audit_stale_seconds'] ?? $defaults['audit_stale_seconds'] ?? 300),
            'auditFailureCacheMinutes' => (int) ($dbSettings['audit_failure_cache_minutes'] ?? $defaults['audit_failure_cache_minutes'] ?? 10),
            'auditMaxAttempts'         => (int) ($dbSettings['audit_max_attempts'] ?? $defaults['audit_max_attempts'] ?? 3),

            'systemTotalRamMb' => (int) ($dbSettings['system_total_ram_mb'] ?? 0),
            // Consistencia con el resto de keys: enmascarar también la de PSI.
            // El PUT corresponiente debe ignorar el valor si llega con
            // bullets (no sobreescribir con placeholder).
            'googlePagespeedApiKey' => !empty($dbSettings['google_pagespeed_api_key']) ? '••••••••' : '',
            'defaultAiProvider'      => $dbSettings['default_ai_provider']       ?? 'claude',
            'openaiApiKey'           => !empty($dbSettings['openai_api_key']) ? '••••••••' : '',
            'openaiModel'            => $dbSettings['openai_model']              ?? 'gpt-4o-mini',
            'anthropicApiKey'        => !empty($dbSettings['anthropic_api_key']) ? '••••••••' : '',
            'anthropicModel'         => $dbSettings['anthropic_model']           ?? 'claude-sonnet-4-5',
            'googleTranslateApiKey'  => !empty($dbSettings['google_translate_api_key']) ? '••••••••' : '',
            'adminEmail' => $dbSettings['admin_email'] ?? '',
            'leadNotificationEmail' => $dbSettings['lead_notification_email'] ?? '',
            'appUrl' => $dbSettings['app_url'] ?? '',
            'leadWebhookUrl' => $dbSettings['lead_webhook_url'] ?? '',
            'leadWebhookSecret' => Outbox::secret(),
            'prospectEmailEnabled' => settingsParseBool($dbSettings['prospect_email_enabled'] ?? null, true),
            'prospectEmailNote' => $dbSettings['prospect_email_note'] ?? '',
            'impactEnabled' => settingsParseBool($dbSettings['impact_enabled'] ?? null, $defaults['impact_enabled']),
            'impactMonthlyVisits' => (int) ($dbSettings['impact_monthly_visits'] ?? $defaults['impact_monthly_visits']),
            'impactConversionRate' => (float) ($dbSettings['impact_conversion_rate'] ?? $defaults['impact_conversion_rate']),
            'impactAvgTicket' => (float) ($dbSettings['impact_avg_ticket'] ?? $defaults['impact_avg_ticket']),
            'impactCurrency' => $dbSettings['impact_currency'] ?? $defaults['impact_currency'],
            'leadCaptureMode' => $dbSettings['lead_capture_mode'] ?? $defaults['lead_capture_mode'],
            'leadGateRequireEmail'    => isset($dbSettings['lead_gate_require_email'])    ? ($dbSettings['lead_gate_require_email'] === '1')    : $defaults['lead_gate_require_email'],
            'leadGateRequireName'     => isset($dbSettings['lead_gate_require_name'])     ? ($dbSettings['lead_gate_require_name'] === '1')     : $defaults['lead_gate_require_name'],
            'leadGateRequireWhatsapp' => isset($dbSettings['lead_gate_require_whatsapp']) ? ($dbSettings['lead_gate_require_whatsapp'] === '1') : $defaults['lead_gate_require_whatsapp'],
            'smtpHost' => $dbSettings['smtp_host'] ?? '',
            'smtpPort' => (int) ($dbSettings['smtp_port'] ?? 587),
            'smtpUsername' => $dbSettings['smtp_username'] ?? '',
            'smtpPassword' => !empty($dbSettings['smtp_password']) ? '••••••••' : '',
            'smtpEncryption' => $dbSettings['smtp_encryption'] ?? 'tls',
            'smtpFromEmail' => $dbSettings['smtp_from_email'] ?? '',
            'smtpFromName' => $dbSettings['smtp_from_name'] ?? 'Imagina Audit',
            'rateLimitMaxPerHour' => (int) ($dbSettings['rate_limit_max_per_hour'] ?? env('RATE_LIMIT_MAX_PER_HOUR', '100')),
            'cacheTtlHours' => (int) round(((int) ($dbSettings['cache_ttl_seconds'] ?? env('CACHE_TTL_SECONDS', '86400'))) / 3600),
            'allowedOrigins' => $dbSettings['allowed_origins'] ?? env('ALLOWED_ORIGIN', '*'),
            'moduleWeights' => $weights,
            'thresholds' => [
                'excellent' => (int) ($dbSettings['threshold_excellent'] ?? $defaults['threshold_excellent']),
                'good' => (int) ($dbSettings['threshold_good'] ?? $defaults['threshold_good']),
                'warning' => (int) ($dbSettings['threshold_warning'] ?? $defaults['threshold_warning']),
            ],
            'textsLang' => $textsLang,
            'salesMessages' => $salesMessages,
            'ctaTitle' => $texts['cta_title'],
            'ctaDescription' => $texts['cta_description'],
            'ctaButtonWhatsappText' => $texts['cta_button_whatsapp_text'],
            'ctaButtonPlansText' => $texts['cta_button_plans_text'],
            'plans' => $plans,
        ];

        // NO incluir admin_password_hash
        Response::success($config);
    } catch (Throwable $e) {
        Logger::error('Error en settings GET: ' . $e->getMessage());
        Response::error(Translator::t('admin_api.settings.fetch_error'), 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $body = Response::getJsonBody();

    // La contraseña y el correo que la recupera dan acceso para siempre: con una
    // sesión que se quedó abierta no basta.
    $savedEmail = (string) Database::getInstance()->scalar("SELECT value FROM settings WHERE `key` = 'admin_email'");
    $newEmail = is_string($body['adminEmail'] ?? null) ? trim($body['adminEmail']) : $savedEmail;
    if (!empty($body['adminPassword']) || ($savedEmail !== '' && $newEmail !== $savedEmail)) {
        if (!RateLimiter::allow('admin-password', RateLimiter::ip(), 10, 900)) {
            Response::error(Translator::t('user_api.password.too_many'), 429);
        }
        $given = $body['currentPassword'] ?? null;
        if (!is_string($given) || !password_verify($given, Auth::passwordHash())) {
            Response::error(Translator::t('admin_api.settings.current_password'), 400);
        }
        RateLimiter::clear('admin-password', RateLimiter::ip());
    }

    try {
        $texts = [];
        foreach ($body as $key => $value) {
            if ($key === 'textsLang' || $key === 'currentPassword') continue;
            if ($key === 'salesMessages' && is_array($value)) {
                foreach ($value as $id => $text) $texts["sales_$id"] = $text;
                continue;
            }
            // No sobreescribir contraseña SMTP con el placeholder
            if ($key === 'smtpPassword' && ($value === '••••••••' || $value === '')) {
                continue;
            }
            // Tampoco pisar las API keys con el placeholder de bullets
            // No sobreescribir keys ya guardadas si llegan enmascaradas
            // o vacías. googlePagespeedApiKey se añadió aquí cuando empezamos
            // a enmascararla también en el GET.
            if (in_array($key, ['openaiApiKey', 'anthropicApiKey', 'googleTranslateApiKey', 'googlePagespeedApiKey'], true)
                && ($value === '••••••••' || $value === '')) {
                continue;
            }

            // Cambio de contraseña admin
            if ($key === 'adminPassword' && !empty($value)) {
                // Mismo mínimo que el wizard de install: 10 chars. Antes el
                // PUT aceptaba cualquier longitud > 0, contradiciendo el
                // install.
                if (strlen($value) < 10) {
                    Response::error(Translator::t('admin_api.settings.password_too_short'), 400);
                }
                $hash = password_hash($value, PASSWORD_BCRYPT);
                $db->setting('admin_password_hash', $hash);
                Auth::keepSession();
                continue;
            }

            // Convertir cacheTtlHours a cache_ttl_seconds
            if ($key === 'cacheTtlHours') {
                $seconds = max(0, (int) $value) * 3600;
                $db->setting('cache_ttl_seconds', (string) $seconds);
                continue;
            }

            // Direcciones que la app usa para enviar datos o enlaces: mejor
            // avisar ahora que descubrirlo cuando un aviso no llega.
            if (in_array($key, ['appUrl', 'leadWebhookUrl'], true)) {
                $value = trim((string) $value);
                if ($value !== '' && (!preg_match('#^https?://[^/\s]+#i', $value) || !filter_var($value, FILTER_VALIDATE_URL))) {
                    Response::error(Translator::t("admin_api.settings.invalid_$key"), 400);
                }
                if ($key === 'appUrl') $value = rtrim($value, '/');
            }
            // A este correo llega el enlace si se olvida la contraseña del panel.
            if ($key === 'adminEmail') {
                $value = trim((string) $value);
                if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    Response::error(Translator::t('admin_api.settings.invalid_adminEmail'), 400);
                }
            }
            // La clave la genera la app y solo se muestra.
            if ($key === 'leadWebhookSecret') continue;
            if (in_array($key, ['impactMonthlyVisits', 'impactConversionRate', 'impactAvgTicket'], true)) {
                $value = max(0, (float) str_replace(',', '.', (string) $value));
                if ($key === 'impactConversionRate') $value = min(100, $value);
            }
            if ($key === 'impactCurrency') {
                $value = strtoupper(trim((string) $value));
                if (!preg_match('/^[A-Z]{3}$/', $value)) Response::error(Translator::t('admin_api.settings.invalid_currency'), 400);
            }

            // Convertir camelCase a snake_case para la DB
            $dbKey = strtolower(preg_replace('/[A-Z]/', '_$0', $key));

            // Lo que tiene su propia pantalla y sus propias comprobaciones (2FA,
            // claves internas, actualizador) no se escribe desde aquí.
            if (preg_match('/^(admin_?2fa|admin_password|cron_|self_call_|update_|plugin_vault_|public_texts_)|secret|token/', $dbKey)) continue;

            if (PublicTexts::isText($dbKey) && is_scalar($value)) {
                $texts[$dbKey] = $value;
                continue;
            }

            // Si es array/objeto, codificar como JSON
            if (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE);
            }
            // Booleans → "1"/"0" para que el GET los lea correctamente
            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            }

            $db->setting($dbKey, (string) $value);
        }
        if ($texts !== []) PublicTexts::save(settingsTextsLang($body['textsLang'] ?? null), $texts);
        Response::success();
    } catch (Throwable $e) {
        Logger::error('Error en settings PUT: ' . $e->getMessage());
        Response::error(Translator::t('admin_api.settings.save_error'), 500);
    }
}

Response::error(Translator::t('api.common.method_not_allowed'), 405);
