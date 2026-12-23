<?php
/**
 * Valores por defecto de configuración
 * Se sobreescriben desde la tabla settings de SQLite
 */

return [
    // Branding
    'company_name' => 'Imagina WP',
    'company_url' => 'https://imaginawp.com',
    'company_whatsapp' => '+573001234567',
    'company_email' => 'hola@imaginawp.com',
    'company_plans_url' => 'https://imaginawp.com/mensualidad',
    'logo_url' => '',

    // Captura de leads. Dos modos:
    //   'upfront' — el formulario público pide URL + datos de contacto de
    //               una vez (comportamiento histórico).
    //   'gated'   — el formulario pide SOLO la URL; tras el escaneo se
    //               muestra un adelanto (score + semáforos) y el resto del
    //               informe queda bloqueado tras un form de captura. Mejor
    //               conversión: el prospecto ya vio su mal score.
    'lead_capture_mode' => 'upfront',
    // En modo gated, qué campos son obligatorios en el form de desbloqueo.
    'lead_gate_require_email' => true,
    'lead_gate_require_name' => false,
    'lead_gate_require_whatsapp' => false,

    // Umbrales del semáforo. Valen igual para una métrica, un módulo y la nota
    // global: excelente ≥92, bueno ≥80, por mejorar ≥50 y crítico por debajo.
    'threshold_excellent' => 92,
    'threshold_good' => 80,
    'threshold_warning' => 50,

    // Pesos de los módulos en la nota global (suman 1.00). Los módulos sin nota
    // (no aplican o no se pudieron medir) no cuentan y el resto se reparte.
    'weight_security' => 0.25,
    'weight_performance' => 0.20,
    'weight_wordpress' => 0.15,
    'weight_seo' => 0.13,
    'weight_page_health' => 0.09,
    'weight_mobile' => 0.07,
    'weight_infrastructure' => 0.07,
    'weight_conversion' => 0.04,
    // El análisis interno (wp-snapshot) tiene su propia nota y no entra en la
    // global: el informe público no lo muestra y ambas notas deben coincidir.
    'weight_wp_internal' => 0,

    // Cuánto resta cada problema: 'soft' | 'normal' | 'strict'.
    'scoring_strictness' => 'normal',

    // Métricas que son el punto de partida de la nota de un módulo en vez de
    // restar (id => peso relativo). Si ninguna tiene valor, el módulo queda sin
    // nota: no se inventa una velocidad que no se pudo medir.
    'scoring_base_metrics' => [
        'performance' => ['pagespeed_mobile' => 0.7, 'pagespeed_desktop' => 0.3],
    ],

    // Métricas / módulos excluidos del cálculo de la nota (siguen apareciendo en
    // el informe como informativos). Editable desde /admin/scoring.
    //   scoring_disabled_metrics  → ["security.dnssec", ...]
    //   scoring_disabled_modules  → ["conversion", ...]
    'scoring_disabled_metrics' => [],
    'scoring_disabled_modules' => [],

    // Peso de cada métrica DENTRO de su módulo. Las que no están pesan 1.
    // Editable desde /admin/scoring.
    'scoring_metric_weights' => [
        // Seguridad
        'security.ssl_valid'              => 3.0,
        'security.source_code_exposure'   => 3.0,
        'security.core_vulnerabilities'   => 3.0,
        'security.plugin_vulnerabilities' => 3.0,
        'security.theme_vulnerabilities'  => 3.0,
        'security.malware_signs'          => 3.0,
        'security.safe_browsing'          => 3.0,
        'security.https_redirect'         => 2.0,
        'security.wp_install_files'       => 2.0,
        'security.weak_tls'               => 1.5,
        'security.security_headers'       => 1.0,
        'security.dmarc'                  => 0.6,
        'security.spf'                    => 0.6,
        'security.dnssec'                 => 0.3,
        'security.exposed_headers'        => 0.4,
        'security.wp_info_files'          => 0.4,
        'security.security_plugin'        => 0.5,
        // Rendimiento: LCP, TBT, CLS… ya están dentro de la nota de PageSpeed
        'performance.fcp'                 => 0,
        'performance.lcp'                 => 0,
        'performance.tbt'                 => 0,
        'performance.cls'                 => 0,
        // Visitas reales según Google: pesa como un problema más
        'performance.core_web_vitals_field' => 1.0,
        // WordPress
        'wordpress.sensitive_files'       => 3.0,
        'wordpress.debug_mode'            => 2.0,
        'wordpress.wp_version'            => 2.0,
        'wordpress.wp_plugins'            => 2.0,
        'wordpress.plugins_abandoned'     => 1.5,
        'wordpress.user_enumeration'      => 1.0,
        'wordpress.xmlrpc_active'         => 0.7,
        // SEO
        'seo.meta_robots'                 => 3.0,
        'seo.title'                       => 1.5,
        'seo.robots'                      => 1.2,
        'seo.h1'                          => 1.0,
        'seo.favicon'                     => 0.4,
        'seo.language'                    => 0.5,
        // Móvil
        'mobile.viewport'                 => 2.5,
        // Servidor
        'infrastructure.domain_expiry'    => 2.5,
        'infrastructure.php_eol'          => 1.5,
        // Salud de la página
        'page_health.html_errors'         => 1.5,
        'page_health.broken_resources'    => 1.5,
        'page_health.doctype'             => 0.5,
    ],

    // Impacto económico de la velocidad. Solo se muestra si hay medición real.
    // El visitante puede ajustar visitas y ticket en el propio informe.
    'impact_enabled' => true,
    'impact_monthly_visits' => 3000,
    'impact_conversion_rate' => 2,         // %
    'impact_avg_ticket' => 50,
    'impact_currency' => 'USD',

    // Textos de fábrica de versiones anteriores. Si una instalación los tiene
    // guardados no los escribió nadie: se cambian por los de ahora (PublicTexts).
    'retired_texts' => [
        'home_seo_description' => ['Analiza tu sitio WordPress en 30 segundos. Seguridad, rendimiento, SEO y más. Recibe un informe gratuito con recomendaciones.'],
        'home_hero_subheadline' => ['Descubre en 30 segundos qué tan seguro, rápido y optimizado está tu sitio web'],
        'home_form_microcopy' => ['Sin instalar nada · 100% externo · Resultados en 30 seg'],
        'sales_security' => ['Implementamos un sistema de seguridad completo: firewall, protección anti-malware, headers de seguridad, protección de login con 2FA, y monitoreo 24/7 de vulnerabilidades.'],
        'sales_backups' => ['Configuramos backups automáticos diarios con retención de 30 días, almacenados fuera del servidor. Incluimos restauración gratuita en caso de emergencia.'],
    ],

    // Planes
    'plans' => [
        ['name' => 'Basic', 'price' => '97', 'currency' => 'USD'],
        ['name' => 'Pro', 'price' => '197', 'currency' => 'USD'],
        ['name' => 'Custom', 'price' => 'Cotizar', 'currency' => 'USD'],
    ],


    // Cola de auditorías
    'audit_max_concurrent' => 3,           // Audits que pueden correr en paralelo
    'audit_stale_seconds' => 300,          // Tras esto, un job 'running' se considera huérfano (5 min de margen)
    'audit_failure_cache_minutes' => 10,   // Si una URL falló en los últimos N min, devolvemos el mismo error sin reprocesar
    'audit_max_attempts' => 3,             // Tras N intentos fallidos, se marca como permanently_failed
    'audit_jobs_retention_days' => 7,      // Cuánto retener jobs completed/failed antes de borrar

    // Retención de informes de auditoría (resultados guardados en `audits`)
    'audits_retention_enabled' => false,   // Master switch del borrado automático
    'audits_retention_months' => 6,        // Informes > N meses se borran (excepto los pinned)

    // Branding — color principal y assets subibles
    'brand_primary_color' => '#3B82F6',
    'logo_url' => '',                      // Imagen del logo (subida por el admin)
    'logo_collapsed_url' => '',            // Logo reducido / marca para sidebar colapsado
    'favicon_url' => '',                   // Favicon público

    // Los textos de la portada, el formulario, el menú y el pie están en
    // locales/{idioma}/public_texts.php: los resuelve PublicTexts.
    'home_seo_og_image' => '',
    'header_external_url' => 'https://imaginawp.com',
    'footer_privacy_url' => '',
];
