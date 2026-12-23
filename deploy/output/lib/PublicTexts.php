<?php
/**
 * Textos de la web pública que el admin puede cambiar: portada, formulario,
 * menú, pie, cierre del informe y mensajes de venta por área.
 *
 * Cada idioma guarda los suyos en `public_texts_{idioma}` (solo lo que se
 * cambió); lo demás sale de las traducciones de la app. Así nunca se mezclan
 * dos idiomas en la misma página.
 *
 * Hasta la 2.7.1 había un único texto para todos los idiomas, en claves sueltas.
 * Se sigue leyendo mientras no se guarde ese idioma en el panel, y no se borra:
 * al volver a una versión anterior todo queda como estaba.
 */
class PublicTexts {
    /** Clave de siempre → texto de fábrica en las traducciones. */
    private const KEYS = [
        'home_seo_title' => 'public_texts.home_seo_title',
        'home_seo_description' => 'public_texts.home_seo_description',
        'home_hero_headline' => 'public_texts.home_hero_headline',
        'home_hero_subheadline' => 'public_texts.home_hero_subheadline',
        'home_form_button_text' => 'public_texts.home_form_button_text',
        'home_form_microcopy' => 'public_texts.home_form_microcopy',
        'home_features_title' => 'public_texts.home_features_title',
        'home_trust_text' => 'public_texts.home_trust_text',
        'form_placeholder_url' => 'public_texts.form_placeholder_url',
        'form_placeholder_name' => 'public_texts.form_placeholder_name',
        'form_placeholder_email' => 'public_texts.form_placeholder_email',
        'form_placeholder_whatsapp' => 'public_texts.form_placeholder_whatsapp',
        'header_compare_text' => 'public_texts.header_compare_text',
        'header_external_text' => 'public_texts.header_external_text',
        'footer_tagline' => 'public_texts.footer_tagline',
        'footer_experience_text' => 'public_texts.footer_experience_text',
        'footer_privacy_text' => 'public_texts.footer_privacy_text',
        'cta_title' => 'modules.cta.title',
        'cta_description' => 'modules.cta.description',
        'cta_button_whatsapp_text' => 'modules.cta.button_whatsapp',
        'cta_button_plans_text' => 'modules.cta.button_plans',
        'sales_wordpress' => 'modules.sales.wordpress',
        'sales_security' => 'modules.sales.security',
        'sales_performance' => 'modules.sales.performance',
        'sales_seo' => 'modules.sales.seo',
        'sales_mobile' => 'modules.sales.mobile',
        'sales_infrastructure' => 'modules.sales.infrastructure',
        'sales_conversion' => 'modules.sales.conversion',
        'sales_page_health' => 'modules.sales.page_health',
        'sales_wp_internal' => 'modules.sales.wp_internal',
        'sales_backups' => 'modules.sales.backups',
    ];

    /** Palabras que delatan el idioma de un texto suelto. */
    private const HINTS = [
        'es' => ' de del la las el los un una tu tus su sus con para por en y que sin más nuestro nuestra nuestros sitio sitios página gratis gratuita auditoría auditar analiza analizar comparar ver planes precios hablar años ',
        'en' => ' the of and your our with for in is are to free site sites page audit analyze compare view plans pricing talk years we ',
    ];

    /** @var array<string, array<string, string>> idioma → textos ya resueltos */
    private static array $resolved = [];

    /** Todos los textos en un idioma. */
    public static function all(?string $lang = null): array {
        $lang ??= Translator::getLang();
        if (isset(self::$resolved[$lang])) return self::$resolved[$lang];
        $texts = self::factory($lang);
        try {
            $own = json_decode((string) Database::getInstance()->scalar(
                "SELECT value FROM settings WHERE `key` = ?", ["public_texts_$lang"]
            ), true);
        } catch (Throwable $e) {
            return $texts; // todavía sin base de datos
        }
        $custom = is_array($own) ? array_map('strval', array_intersect_key($own, self::KEYS)) : self::legacy($lang);
        return self::$resolved[$lang] = array_merge($texts, $custom);
    }

    public static function get(string $key, ?string $lang = null): string {
        return self::all($lang)[$key] ?? '';
    }

    public static function isText(string $key): bool {
        return isset(self::KEYS[$key]);
    }

    /** Guarda los textos de un idioma; los que no vienen se quedan como están. */
    public static function save(string $lang, array $values): void {
        $factory = self::factory($lang);
        $texts = array_merge(self::all($lang), array_map(fn($v) => trim((string) $v), array_intersect_key($values, self::KEYS)));
        $custom = [];
        foreach ($texts as $key => $value) {
            // El informe no puede quedarse sin estos: en blanco vuelve el de fábrica.
            if ($value === '' && preg_match('/^(cta|sales)_/', $key)) continue;
            if ($value !== $factory[$key]) $custom[$key] = $value;
        }
        Database::getInstance()->setting(
            "public_texts_$lang",
            json_encode((object) $custom, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        );
        self::reset();
    }

    /** Un informe lleva siempre los mensajes de venta que hay ahora, en su idioma. */
    public static function refreshSales(array $result, string $lang): array {
        $texts = self::all($lang);
        foreach ((array) ($result['modules'] ?? []) as $i => $m) {
            $text = $texts['sales_' . ($m['id'] ?? '')] ?? '';
            if ($text !== '') $result['modules'][$i]['salesMessage'] = $text;
        }
        return $result;
    }

    public static function reset(): void {
        self::$resolved = [];
    }

    private static function factory(string $lang): array {
        return ReportSummary::inLang($lang, fn() => array_map(fn($k) => Translator::t($k), self::KEYS));
    }

    /**
     * Lo que se había escrito en las claves sueltas, si es de este idioma. Lo
     * que coincide con un texto de fábrica no lo escribió nadie.
     */
    private static function legacy(string $lang): array {
        $rows = Database::getInstance()->query(
            "SELECT `key`, value FROM settings WHERE `key` LIKE 'home%' OR `key` LIKE 'form%' OR `key` LIKE 'header%'
                OR `key` LIKE 'footer%' OR `key` LIKE 'cta%' OR `key` LIKE 'sales%'"
        );
        $values = array_column($rows, 'value', 'key');
        // Los mensajes por área se guardaban juntos en una clave que nadie leía.
        $sales = json_decode((string) ($values['sales_messages'] ?? ''), true);
        foreach (is_array($sales) ? $sales : [] as $id => $text) $values["sales_$id"] = (string) $text;

        $defaults = require dirname(__DIR__) . '/config/defaults.php';
        $factories = [self::factory('es'), self::factory('en')];
        $custom = [];
        foreach (array_intersect_key($values, self::KEYS) as $key => $value) {
            $value = trim((string) $value);
            if ($value === '' && preg_match('/^(cta|sales)_/', $key)) continue;
            $shipped = [...($defaults['retired_texts'][$key] ?? []), ...array_column($factories, $key)];
            if (in_array($value, $shipped, true)) continue;
            $written = self::guessLang($value);
            if ($written === null || $written === $lang) $custom[$key] = $value;
        }
        return $custom;
    }

    /** 'es', 'en' o null si el texto no da pistas (una marca, un teléfono). */
    private static function guessLang(string $text): ?string {
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $hits = array_map(fn($list) => count(array_filter($words, fn($w) => str_contains($list, " $w "))), self::HINTS);
        if (preg_match('/[áéíóúñ¿¡]/iu', $text)) $hits['es'] += 2;
        return $hits['es'] === $hits['en'] ? null : ($hits['es'] > $hits['en'] ? 'es' : 'en');
    }
}
