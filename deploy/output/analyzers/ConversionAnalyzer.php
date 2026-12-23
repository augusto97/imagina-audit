<?php
/**
 * Conversión: medición, formas de contacto, textos legales y herramientas de
 * marketing.
 *
 * Solo puntúa lo que le hace falta a cualquier negocio: medir visitas, poder
 * contactarlo y tener su política de datos. No usar un pixel, un chat o
 * notificaciones push es una decisión: se sugiere cuando ayuda y no resta.
 */

class ConversionAnalyzer {
    private const CHATS = [
        'Tawk.to' => '#embed\.tawk\.to#i', 'Crisp' => '#client\.crisp\.chat#i', 'Intercom' => '#widget\.intercom\.io|js\.intercomcdn\.com#i',
        'Tidio' => '#code\.tidio\.co#i', 'JivoChat' => '#code\.jivosite\.com|code\.jivo\.ru#i', 'Drift' => '#js\.driftt?\.com#i',
        'Zendesk' => '#static\.zdassets\.com/ekr#i', 'LiveChat' => '#cdn\.livechatinc\.com#i', 'Smartsupp' => '#smartsuppchat\.com#i',
        'Chatwoot' => '#/packs/js/sdk\.js|chatwootSDK#', 'HubSpot Chat' => '#js(?:-[a-z]+\d)?\.usemessages\.com#i', 'Freshchat' => '#wchat\.freshchat\.com#i',
        'Zoho SalesIQ' => '#salesiq\.zoho(?:public)?\.com#i', 'ManyChat' => '#widget\.manychat\.com#i', 'Messenger' => '#xfbml\.customerchat\.js#i',
    ];
    private const WHATSAPP = '#(?:https?:)?//(?:wa\.me|api\.whatsapp\.com|web\.whatsapp\.com|chat\.whatsapp\.com|wa\.link)/|whatsapp://send|/plugins/(?:creame-whatsapp-me|click-to-chat-for-whatsapp|wp-whatsapp|nta-whatsapp)#i';
    private const PUSH = [
        'OneSignal' => '#cdn\.onesignal\.com#i', 'PushEngage' => '#clientcdn\.pushengage\.com#i', 'Webpushr' => '#cdn\.webpushr\.com#i',
        'Pushwoosh' => '#cdn\.pushwoosh\.com#i', 'CleverPush' => '#static\.cleverpush\.com#i', 'Gravitec' => '#cdn\.gravitec\.net#i', 'iZooto' => '#cdn\.izooto\.com#i',
    ];
    private const EMAIL = [
        'Mailchimp' => '#\.list-manage\.com/|chimpstatic\.com|/plugins/mailchimp-for-wp/|\bmc4wp-form\b#i', 'Brevo' => '#sibforms\.com|sibautomation\.com|cdn\.brevo\.com|/plugins/mailin/#i',
        'MailerLite' => '#(?:static|assets|groot)\.mailerlite\.com#i', 'Kit (ConvertKit)' => '#\.convertkit\.com|\.kit\.com/\w+/index\.js|f\.convertkit#i',
        'ActiveCampaign' => '#trackcmp\.net|\.activehosted\.com#i', 'GetResponse' => '#(?:app|an)\.getresponse\.com|gr-cdn\.com#i', 'AWeber' => '#forms\.aweber\.com#i',
        'Klaviyo' => '#static\.klaviyo\.com#i', 'Constant Contact' => '#static\.ctctcdn\.com|constantcontact\.com/signup#i', 'MailPoet' => '#/plugins/mailpoet/|\bmailpoet_form\b#i',
        'The Newsletter Plugin' => '#/plugins/newsletter/|\btnp-subscription\b#i', 'FluentCRM' => '#/plugins/fluent-crm/#i', 'HubSpot Forms' => '#js(?:-[a-z]+\d)?\.hsforms\.net#i',
    ];
    private const FORMS = [
        'Contact Form 7' => '#\bwpcf7-form\b|/plugins/contact-form-7/#', 'Gravity Forms' => '#\bgform_wrapper\b|/plugins/gravityforms/#', 'WPForms' => '#\bwpforms-(?:form|container)\b#',
        'Elementor Forms' => '#\belementor-(?:form|widget-form)\b#', 'Formidable Forms' => '#\bfrm_forms\b|/plugins/formidable/#', 'Ninja Forms' => '#\bnf-form-(?:cont|content)\b#',
        'Fluent Forms' => '#\bfluentform\b|/plugins/fluentform/#', 'Forminator' => '#\bforminator-(?:ui|custom-form)\b#', 'JetFormBuilder' => '#\bjet-form-builder\b#', 'Bit Form' => '#/plugins/bit-form/|\bbit-form\b#',
    ];
    private const NETWORKS = [
        'facebook.com' => 'Facebook', 'fb.com' => 'Facebook', 'instagram.com' => 'Instagram', 'twitter.com' => 'X (Twitter)', 'x.com' => 'X (Twitter)',
        'linkedin.com' => 'LinkedIn', 'youtube.com' => 'YouTube', 'tiktok.com' => 'TikTok', 'pinterest.com' => 'Pinterest', 'threads.net' => 'Threads',
        'threads.com' => 'Threads', 'bsky.app' => 'Bluesky', 'github.com' => 'GitHub', 't.me' => 'Telegram',
    ];
    /** Herramientas de aviso de cookies. */
    private const CONSENT = '#cookiebot\.com|\bCookiebot\b|cookieyes|cookie-law-info|complianz|\bcmplz|cookie-notice|onetrust|optanon|cdn\.cookielaw\.org|iubenda|quantcast|__tcfapi|didomi|usercentrics|borlabs-cookie|moove_gdpr|termly\.io|osano\.com|klaro(?:\.min)?\.js|tarteaucitron|cookiefirst|real-cookie-banner|axeptio|fundingchoicesmessages|cookie[-_ ]?(?:consent|banner|bar|popup|policy-popup)#i';
    private const LEGAL = '#privac[iy]|aviso[-_ ]?legal|legal[-_ ]?(?:notice|information)|t[eé]rminos|termos|\bterms\b|condiciones|condi[cç][oõ]es|cookie[-_ ]?polic|pol[ií]tica[-_ ]de[-_ ]cookies|(?:tratamiento|protecci[oó]n|manejo)[-_ ]de[-_ ](?:los[-_ ])?datos|datos[-_ ]personales|habeas[-_ ]?data|\blegal(?:es)?\b|\bgdpr\b|\brgpd\b|impressum|datenschutz#iu';

    /** Páginas armadas con un empaquetador de JavaScript (Next.js, Nuxt, Vite, CRA…). */
    private const BUNDLED = '#/_next/static/|/_nuxt/|/static/js/main\.[\w-]+\.(?:chunk\.)?js|/assets/index-[\w-]{8}\.js|/_astro/|/_app/immutable/|/page-data/app-data\.json#';

    private HtmlParser $parser;
    private TrackingTools $tracking;
    /** @var array[] Enlaces de la página, con su host en minúsculas */
    private array $links = [];

    public function __construct(private string $html, private string $url) {
        $this->html = str_replace('\\/', '/', $html);
        $this->parser = (new HtmlParser())->loadHtml($html);
        $this->tracking = new TrackingTools($this->html);
        foreach ($this->parser->getLinks() as $link) {
            $this->links[] = $link + ['host' => preg_replace('/^(?:www|m|es|mobile)\./', '', strtolower((string) parse_url($link['href'], PHP_URL_HOST)))];
        }
    }

    public function analyze(): array {
        return ModuleResult::build('conversion', 'bar-chart-3', [
            $this->checkAnalytics(),
            $this->checkContact(),
            $this->checkLegal(),
            $this->checkChat(),
            $this->checkEmailMarketing(),
            $this->checkSocialMedia(),
            // Solo se mencionan si están: no tenerlos no es un problema.
            $this->tool('tag_manager', 'gtm', array_keys(TrackingTools::containerUrls($this->html))),
            $this->tool('facebook_pixel', 'fb', $this->tracking->names('pixel')),
            $this->tool('google_ads', 'ads', $this->tracking->names('ads', 'publisher')),
            $this->tool('push_notifications', 'push', $this->match(self::PUSH)),
        ]);
    }

    private function match(array $rules): array {
        return array_keys(array_filter($rules, fn($pattern) => (bool) preg_match($pattern, $this->html)));
    }

    private function checkAnalytics(): array {
        $names = array_merge($this->tracking->names('analytics'), $this->tracking->names('behavior'));
        $state = match (true) {
            $names !== [] => 'ok',
            // Hay un contenedor que no se pudo abrir: puede estar ahí dentro.
            $this->tracking->unread !== [] => 'unknown',
            $this->tracking->names('retired') !== [] => 'retired',
            // La medición puede ir dentro del código de la aplicación (así la carga nextjs.org).
            preg_match(self::BUNDLED, $this->html) === 1 => 'bundled',
            default => 'none',
        };
        $vars = ['list' => implode(', ', $names)];
        return Scoring::createMetric(
            'analytics',
            Translator::t('conversion.analytics.name'),
            in_array($state, ['unknown', 'bundled'], true) ? null : $state === 'ok',
            Translator::t("conversion.analytics.display.$state", $vars),
            ['ok' => 100, 'unknown' => null, 'bundled' => null, 'retired' => 55, 'none' => 55][$state],
            Translator::t("conversion.analytics.desc.$state", $vars),
            in_array($state, ['retired', 'none'], true) ? Translator::t('conversion.analytics.recommend') : '',
            Translator::t('conversion.analytics.solution'),
            ['detected' => $names]
        );
    }

    /** Cualquier vía sirve: formulario, WhatsApp, teléfono, correo o página de contacto. */
    private function checkContact(): array {
        $ways = [];
        $forms = $this->match(self::FORMS);
        if (!$forms) {
            $xpath = new DOMXPath($this->parser->dom());
            // Un buscador o un inicio de sesión no son formas de contacto.
            $contact = $xpath->query('//form[.//textarea[@name] or .//input[@type="email"] or .//input[@type="tel"]][not(.//input[@type="password"]) and not(@role="search")]');
            if ($contact && $contact->length > 0) $forms = [''];
        }
        if ($forms) $ways['form'] = implode(', ', array_filter($forms));
        if (preg_match(self::WHATSAPP, $this->html)) $ways['whatsapp'] = '';
        foreach ($this->links as $link) {
            $href = strtolower($link['href']);
            if (str_starts_with($href, 'tel:')) $ways['phone'] = '';
            if (str_starts_with($href, 'mailto:') || str_contains($href, '/cdn-cgi/l/email-protection')) $ways['email'] = '';
            if (preg_match('#contact|contato|kontakt|escr[ií]benos|habla-?con|cotiza#iu', $href . ' ' . $link['text']) && !preg_match('#^(?:tel|mailto):#', $href)) $ways['page'] = '';
        }
        if ($this->match(self::CHATS)) $ways['chat'] = '';

        $list = implode(', ', array_map(fn($way, $detail) => Translator::t("conversion.forms.way.$way") . ($detail !== '' ? " ($detail)" : ''), array_keys($ways), $ways));
        $state = $ways ? 'ok' : 'none';
        return Scoring::createMetric(
            'forms',
            Translator::t('conversion.forms.name'),
            count($ways),
            Translator::t("conversion.forms.display.$state", ['list' => $list]),
            $ways ? 100 : 55,
            Translator::t("conversion.forms.desc.$state", ['list' => $list]),
            $ways ? '' : Translator::t('conversion.forms.recommend'),
            Translator::t('conversion.forms.solution'),
            ['detected' => array_keys($ways)]
        );
    }

    /**
     * Página legal y aviso de cookies. Qué exige la ley depende del país, así
     * que se describe lo que se ve y no se acusa de incumplir una norma.
     */
    private function checkLegal(): array {
        $page = null;
        foreach ($this->links as $link) {
            if (preg_match(self::LEGAL, urldecode($link['href']) . ' ' . $link['text'])) { $page = $link; break; }
        }
        $banner = (bool) preg_match(self::CONSENT, $this->html);
        $state = match (true) {
            $page === null && !$banner => 'none',
            $page !== null && !$banner && $this->tracking->setsTrackingCookies() => 'no_banner',
            default => 'ok',
        };
        return Scoring::createMetric(
            'cookies_legal',
            Translator::t('conversion.cookies.name'),
            $page !== null,
            Translator::t("conversion.cookies.display.$state"),
            ['ok' => 100, 'no_banner' => 85, 'none' => 60][$state],
            Translator::t("conversion.cookies.desc.$state"),
            $state === 'ok' ? '' : Translator::t("conversion.cookies.recommend.$state"),
            Translator::t('conversion.cookies.solution'),
            ['legalPage' => $page['href'] ?? null, 'cookieNotice' => $banner]
        );
    }

    private function checkChat(): array {
        $names = $this->match(self::CHATS);
        if (preg_match(self::WHATSAPP, $this->html)) $names[] = 'WhatsApp';
        return $this->suggestion('chat', 'chat', $names);
    }

    private function checkEmailMarketing(): array {
        return $this->suggestion('email_marketing', 'email', $this->match(self::EMAIL));
    }

    private function checkSocialMedia(): array {
        $names = [];
        foreach ($this->links as $link) {
            // El botón de compartir no es un perfil de la empresa.
            if (isset(self::NETWORKS[$link['host']]) && !preg_match('#/(?:sharer?|intent|share-offsite|shareArticle|pin/create)\b#i', $link['href'])) $names[self::NETWORKS[$link['host']]] = true;
        }
        return $this->suggestion('social_media', 'social', array_keys($names));
    }

    /** Informa si está; si no, lo sugiere sin restar. */
    private function suggestion(string $id, string $key, array $names): array {
        $state = $names ? 'ok' : 'none';
        $vars = ['list' => implode(', ', $names), 'count' => count($names)];
        return Scoring::createMetric(
            $id,
            Translator::t("conversion.$key.name"),
            count($names),
            Translator::t("conversion.$key.display.$state", $vars),
            null,
            Translator::t("conversion.$key.desc.$state", $vars),
            $names ? '' : Translator::t("conversion.$key.recommend"),
            Translator::t("conversion.$key.solution"),
            ['detected' => $names]
        );
    }

    private function tool(string $id, string $key, array $names): ?array {
        if (!$names) return null;
        $vars = ['list' => implode(', ', $names)];
        return Scoring::createMetric(
            $id,
            Translator::t("conversion.$key.name"),
            true,
            $vars['list'],
            null,
            Translator::t("conversion.$key.desc", $vars),
            '',
            Translator::t("conversion.$key.solution"),
            ['detected' => $names]
        );
    }
}
