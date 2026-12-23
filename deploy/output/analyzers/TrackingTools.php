<?php
/**
 * Herramientas de medición y publicidad que usa la página, incluidas las que
 * se cargan desde Google Tag Manager.
 *
 * Casi todos los sitios profesionales ponen Analytics dentro de Tag Manager:
 * mirando solo el HTML se les decía "no tienes Analytics". El contenedor es un
 * archivo público que descarga cualquier visitante, así que se revisa también.
 */

class TrackingTools {
    /** nombre => [tipo, expresión]. Exigen el dominio o la llamada real de cada servicio. */
    private const TOOLS = [
        'Google Analytics 4' => ['analytics', '#gtag/js\?(?:[^"\'\s]*&(?:amp;)?)?id=GT?-[A-Z0-9]|["\']G-[A-Z0-9]{8,12}["\']#'],
        'Matomo' => ['analytics', '#matomo\.(?:js|php)|piwik\.(?:js|php)|cdn\.matomo\.cloud#i'],
        'Plausible' => ['analytics', '#//plausible\.io/js/|data-domain=["\'][^"\']+["\'][^>]+/js/(?:script|plausible)[\w.\-]*\.js#i'],
        'Fathom' => ['analytics', '#cdn\.usefathom\.com#i'],
        'Umami' => ['analytics', '#data-website-id=["\'][0-9a-f\-]{36}#i'],
        'Simple Analytics' => ['analytics', '#scripts\.simpleanalyticscdn\.com#i'],
        'Cloudflare Web Analytics' => ['analytics', '#static\.cloudflareinsights\.com/beacon#i'],
        'Vercel Analytics' => ['analytics', '#/_vercel/(?:insights|speed-insights)/|va\.vercel-scripts\.com#i'],
        'Jetpack Stats' => ['analytics', '#//(?:stats|pixel)\.wp\.com/(?:e-\d|[gb]\.gif)#i'],
        'Adobe Analytics' => ['analytics', '#assets\.adobedtm\.com|\.sc\.omtrdc\.net|\.2o7\.net#i'],
        'Yandex Metrica' => ['analytics', '#mc\.yandex\.(?:ru|com)/metrika#i'],
        'HubSpot' => ['analytics', '#//js(?:-[a-z]+\d)?\.(?:hs-scripts|hs-analytics)\.(?:com|net)#i'],
        'Mixpanel' => ['analytics', '#cdn\.mxpnl\.com|cdn\.mixpanel\.com#i'],
        'Amplitude' => ['analytics', '#cdn\.amplitude\.com#i'],
        'Segment' => ['analytics', '#cdn\.segment\.com/analytics\.js#i'],
        'PostHog' => ['analytics', '#[\w\-]+\.(?:i\.)?posthog\.com#i'],
        'Chartbeat' => ['analytics', '#static\.chartbeat\.com#i'],
        'Comscore' => ['analytics', '#\.scorecardresearch\.com#i'],
        'Microsoft Clarity' => ['behavior', '#(?:www\.)?clarity\.ms/tag|https?://(?:www\.)?clarity\.ms/#i'],
        'Hotjar' => ['behavior', '#static\.hotjar\.com|\bhjSettings\b#i'],
        'Universal Analytics' => ['retired', '#["\'=]UA-\d{4,10}-\d{1,4}\b#'],
        'Meta Pixel' => ['pixel', '#connect\.facebook\.net/[^"\'\s]*/fbevents\.js|\bfbq\s*\(\s*["\']init|facebook\.com/tr\?id=\d#i'],
        'TikTok Pixel' => ['pixel', '#analytics\.tiktok\.com/i18n/pixel#i'],
        'LinkedIn Insight' => ['pixel', '#snap\.licdn\.com/li\.lms-analytics|px\.ads\.linkedin\.com#i'],
        'Google Ads' => ['ads', '#["\'=/]AW-\d{8,12}\b|googleadservices\.com/pagead/conversion|\bgoogle_conversion_id\b#'],
        'Microsoft Ads' => ['ads', '#bat\.bing\.com/bat\.js#i'],
        'Google AdSense' => ['publisher', '#pagead2\.googlesyndication\.com/pagead/js/adsbygoogle#i'],
    ];

    /** @var array<string, string[]> tipo → nombres */
    private array $found = [];
    /** Contenedores que no se pudieron leer */
    public array $unread = [];

    public function __construct(private string $html) {
        $sources = [$this->html = str_replace('\\/', '/', $html)];
        foreach (self::containerUrls($this->html) as $id => $url) {
            $response = Fetcher::get($url, 6, true, 0);
            if ($response['statusCode'] === 200 && $response['body'] !== '') $sources[] = str_replace('\\/', '/', $response['body']);
            else $this->unread[] = $id;
        }
        foreach (self::TOOLS as $name => [$type, $pattern]) {
            foreach ($sources as $source) {
                if (preg_match($pattern, $source)) {
                    $this->found[$type][] = $name;
                    break;
                }
            }
        }
    }

    /** Contenedores de Tag Manager de la página (máximo 2): id → dirección. */
    public static function containerUrls(string $html): array {
        // La página puede nombrarlo en el script, en el <noscript> o como dato.
        if (!preg_match_all('/\bGTM-[A-Z0-9]{5,9}\b/', $html, $m)) return [];
        $urls = [];
        foreach (array_slice(array_values(array_unique($m[0])), 0, 2) as $id) $urls[$id] = "https://www.googletagmanager.com/gtm.js?id=$id";
        return $urls;
    }

    /** Nombres encontrados de uno o varios tipos. */
    public function names(string ...$types): array {
        return array_merge([], ...array_map(fn($t) => $this->found[$t] ?? [], $types));
    }

    /** ¿La página deja cookies de medición o publicidad? */
    public function setsTrackingCookies(): bool {
        $cookieless = ['Plausible', 'Fathom', 'Umami', 'Simple Analytics', 'Cloudflare Web Analytics', 'Vercel Analytics'];
        return (bool) array_diff($this->names('analytics', 'behavior', 'pixel', 'ads', 'publisher'), $cookieless);
    }
}
