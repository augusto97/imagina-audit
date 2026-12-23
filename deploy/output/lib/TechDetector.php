<?php
/**
 * Detecta el stack tecnológico del sitio a partir del HTML, headers y scripts.
 * Esta información es puramente informativa — no afecta el score.
 *
 * Cada regla busca la huella real de la herramienta (su archivo, su clase o su
 * llamada). Buscar la palabra suelta hacía que "reacciones" fuera React,
 * "rectangular" Angular y "fundation" un framework.
 */

class TechDetector {
    private const PAGE_BUILDERS = [
        'Elementor' => '#/plugins/elementor(?:-pro)?/|class=["\'][^"\']*\belementor-(?:element|section|widget|kit-\d)#i',
        'Divi Builder' => '#\bet_pb_(?:section|row|column|module)|/themes/(?:Divi|Extra)/|/plugins/divi-builder/|/et-core/#',
        'Beaver Builder' => '#\bfl-builder-content|/plugins/(?:bb-plugin|beaver-builder)#',
        'WPBakery' => '#\bvc_row\b|\bwpb_(?:wrapper|row|column)|/js_composer/#',
        'Bricks Builder' => '#\bbrxe-|/themes/bricks/#',
        'Oxygen Builder' => '#/plugins/oxygen/|\bct-section-inner-wrap\b|id=["\']oxygen-#',
        'Breakdance' => '#/plugins/breakdance/|\bbde-(?:section|columns|heading)#',
        'Brizy' => '#/plugins/brizy|\bbrz-(?:section|root)#',
        'Avada Builder' => '#\bfusion-builder-|/plugins/fusion-builder/#',
        'Greenshift' => '#/plugins/greenshift-|\bgspb_#',
        'Kadence Blocks' => '#/plugins/kadence-blocks/|\bwp-block-kadence-#',
        'Spectra' => '#/plugins/ultimate-addons-for-gutenberg/|\bwp-block-uagb-#',
        'GenerateBlocks' => '#/plugins/generateblocks/|\bgb-(?:container|headline)#',
    ];
    private const ECOMMERCE = [
        'WooCommerce' => '#/plugins/woocommerce/|\bwoocommerce-(?:page|js|no-js)\b|\bwc-block-(?:grid|components)#',
        'Easy Digital Downloads' => '#/plugins/easy-digital-downloads#',
        'Shopify' => '#cdn\.shopify\.com|Shopify\.theme#',
        'Ecwid' => '#app\.ecwid\.com|\becwid_script_#',
        'PrestaShop' => '#\bprestashop\s*=\s*\{|name=["\']generator["\'][^>]+PrestaShop#i',
        'Magento' => '#data-mage-init|text/x-magento-init#',
        'BigCommerce' => '#cdn\d*\.bigcommerce\.com#',
        'VTEX' => '#\.vtexassets\.com|\.vteximg\.com#',
        'Tiendanube' => '#\.(?:mitiendanube|tiendanube)\.com|\bdcdn[\w\-]*\.mitiendanube#',
    ];
    private const CACHE = [
        'WP Rocket' => '#This website is like a Rocket|/cache/(?:min|background-css)/|/plugins/wp-rocket/|\bRocketLazyLoadScripts\b|type=["\']rocketlazyloadscript#i',
        'LiteSpeed Cache' => '#LiteSpeed Cache|/litespeed/(?:css|js)/|/plugins/litespeed-cache/|data-lazyloaded=["\']1#i',
        'W3 Total Cache' => '#W3 Total Cache|/cache/minify/#',
        'WP Super Cache' => '#WP[- ]Super[- ]Cache#',
        'WP Fastest Cache' => '#WP Fastest Cache|/cache/wpfc-minified/#',
        'WP-Optimize' => '#WP-Optimize|/plugins/wp-optimize#',
        'Autoptimize' => '#/cache/autoptimize/#',
        'Breeze' => '#/cache/breeze-minification/|/plugins/breeze/#',
        'Swift Performance' => '#/cache/swift-performance/|Swift Performance#',
        'Cache Enabler' => '#Cache Enabler by KeyCDN#',
        'NitroPack' => '#nitropack(?:_|-|\.io|cdn)#i',
        'FlyingPress' => '#/cache/flying-press/|flying-press#',
        'SiteGround Optimizer' => '#/siteground-optimizer-assets/|/plugins/sg-cachepress/#',
        'Hummingbird' => '#/hummingbird-assets/|/plugins/hummingbird-performance/#',
        'Perfmatters' => '#/plugins/perfmatters/|/cache/perfmatters/#',
        'Jetpack Boost' => '#/boost-cache/|/plugins/jetpack-boost/#',
    ];
    private const SEO = [
        'Yoast SEO' => '#Yoast SEO (?:Premium )?plugin|yoast-schema-graph|/plugins/wordpress-seo#',
        'Rank Math' => '#Rank Math|rank-math-schema|/plugins/seo-by-rank-math#',
        'All in One SEO' => '#All in One SEO|aioseo-schema|/plugins/all-in-one-seo-pack#',
        'SEOPress' => '#/plugins/wp-seopress|<!--[^>]*SEOPress#i',
        'The SEO Framework' => '#The SEO Framework#',
        'Squirrly SEO' => '#Squirrly SEO|/plugins/squirrly-seo#',
        'Slim SEO' => '#Slim SEO|/plugins/slim-seo#',
    ];
    private const SECURITY = [
        'Wordfence' => '#/plugins/wordfence/|\bwordfence_(?:lh|syncAttackData)|wordfence_syncAttackData#',
        'Sucuri' => '#/plugins/sucuri-scanner/#',
        'Solid Security' => '#/plugins/better-wp-security|/plugins/ithemes-security#',
        'All-In-One Security' => '#/plugins/all-in-one-wp-security-and-firewall/#',
        'Really Simple Security' => '#/plugins/really-simple-ssl|data-rsssl=#',
        'Shield Security' => '#/plugins/wp-simple-firewall/#',
        'CleanTalk' => '#/plugins/cleantalk-spam-protect/|ct_bot_detector#',
        'Cloudflare Turnstile' => '#challenges\.cloudflare\.com/turnstile#',
        'reCAPTCHA' => '#(?:google|recaptcha)\.(?:com|net)/recaptcha/#',
        'hCaptcha' => '#js\.hcaptcha\.com#',
    ];
    private const JS = [
        'jQuery' => '#/jquery(?:[.\-](?:min|slim|core|migrate|\d)[\w.\-]*)?\.js|/jquery/|\bjQuery\s*\(#',
        'React' => '#/react(?:-dom)?(?:[.@\-](?:production|development|min|\d)[\w.\-/]*)?\.js|data-reactroot|__REACT_DEVTOOLS|/_next/static/|\b_reactRootContainer#',
        'Next.js' => '#/_next/static/|id=["\']__NEXT_DATA__#',
        'Vue.js' => '#/vue(?:[.@\-](?:global|runtime|min|esm|prod|\d)[\w.\-/]*)?\.js|\bdata-v-[0-9a-f]{8}\b|\bdata-v-app\b#',
        'Nuxt' => '#/_nuxt/|__NUXT__#',
        'Angular' => '#\bng-version=|/angular(?:[.\-](?:min|\d)[\w.\-]*)?\.js|<app-root#',
        'Svelte' => '#\bsvelte-[a-z0-9]{6,7}\b|/_app/immutable/#',
        'Astro' => '#<astro-island|/_astro/#',
        'Alpine.js' => '#/alpine(?:js)?(?:[.@/\-][\w.@/\-]*)?\.js|\bx-data=#',
        'GSAP' => '#/gsap(?:[.@/\-][\w.@/\-]*)?\.js|/TweenMax(?:\.min)?\.js|/ScrollTrigger(?:\.min)?\.js#',
        'Swiper' => '#/swiper(?:-bundle)?[\w.@/\-]*\.(?:js|css)|class=["\'][^"\']*\bswiper-(?:wrapper|container)\b#',
        'Slick Slider' => '#/slick(?:[.\-](?:min|theme|carousel))?\.(?:min\.)?(?:js|css)|\bslick-(?:slider|track)\b#',
        'Owl Carousel' => '#owl\.carousel(?:\.min)?\.(?:js|css)#',
        'Fancybox' => '#/(?:jquery\.)?fancybox[\w.@/\-]*\.(?:js|css)#',
        'Three.js' => '#/three(?:[.@/\-](?:module|min|\d)[\w.@/\-]*)?\.js#',
        'htmx' => '#/htmx(?:\.org)?[\w.@/\-]*\.js|\bhx-(?:get|post)=#',
    ];
    private const CSS = [
        'Bootstrap' => '#/bootstrap(?:[.@/\-][\w.@/\-]*)?\.(?:css|js)|class=["\'][^"\']*\bcol-(?:xs|sm|md|lg|xl)-\d#',
        'Tailwind CSS' => '#cdn\.tailwindcss\.com|/tailwind(?:css)?[\w.@/\-]*\.css|--tw-[a-z]|class=["\'][^"\']*\b(?:sm|md|lg|xl):(?:flex|grid|hidden|block|w-|px?-|text-|grid-cols-)#',
        'Foundation' => '#/foundation(?:-sites)?(?:[.@\-](?:min|\d)[\w.\-/]*)?\.(?:css|js)\b#',
        'Bulma' => '#/bulma(?:[.@/\-][\w.@/\-]*)?\.css#',
        'Materialize' => '#/materialize(?:[.\-](?:min|\d)[\w.\-]*)?\.(?:css|js)#',
        'UIkit' => '#/uikit(?:[.@/\-][\w.@/\-]*)?\.(?:css|js)|\buk-(?:grid|container|navbar)\b#',
    ];
    private const FONT_SERVICES = [
        'Adobe Fonts' => '#use\.typekit\.net|p\.typekit\.net#',
        'Bunny Fonts' => '#fonts\.bunny\.net#',
        'Font Awesome' => '#/font-?awesome[\w.@/\-]*\.(?:css|js|woff2?)|kit\.fontawesome\.com|use\.fontawesome\.com#i',
    ];

    private HtmlParser $parser;
    private string $host;

    public function __construct(private string $html, private array $headers, string $url = '', private string $httpVersion = '') {
        $this->html = str_replace('\\/', '/', $html);
        $this->host = (string) parse_url($url, PHP_URL_HOST);
        $this->parser = (new HtmlParser())->loadHtml($html);
    }

    /**
     * Detecta todas las tecnologías y retorna un array organizado por categoría
     */
    public function detect(): array {
        $builders = $this->match(self::PAGE_BUILDERS);
        if (preg_match('/class=["\'][^"\']*\bwp-block-/', $this->html)) $builders[] = Translator::t('tech.gutenberg_blocks');
        $cache = $this->match(self::CACHE);
        if (isset($this->headers['x-litespeed-cache']) && !in_array('LiteSpeed Cache', $cache, true)) $cache[] = 'LiteSpeed Cache';

        return [
            'server' => $this->server(),
            'cms' => $this->cms(),
            'pageBuilder' => $builders,
            'ecommerce' => $this->match(self::ECOMMERCE),
            'cachePlugin' => $cache,
            'seoPlugin' => $this->match(self::SEO),
            'securityPlugin' => $this->match(self::SECURITY),
            'jsLibraries' => $this->match(self::JS),
            'cssFramework' => $this->match(self::CSS),
            'fonts' => $this->fonts(),
            'cdn' => SiteHosting::cdn($this->headers),
            'analytics' => $this->analytics(),
            'phpVersion' => preg_match('#PHP/([\d.]+)#i', $this->headers['x-powered-by'] ?? '', $m) ? $m[1] : null,
            'httpProtocol' => $this->httpVersion !== '' ? "HTTP/{$this->httpVersion}" : null,
            'hostingInfo' => $this->host === '' ? null : SiteHosting::lookup($this->host),
            'domainInfo' => $this->domain(),
        ];
    }

    /** @param array<string, string> $rules nombre → expresión */
    private function match(array $rules): array {
        return array_keys(array_filter($rules, fn($pattern) => (bool) preg_match($pattern, $this->html)));
    }

    private function server(): ?string {
        $server = trim($this->headers['server'] ?? '');
        foreach (['openresty' => 'OpenResty', 'nginx' => 'Nginx', 'apache' => 'Apache', 'litespeed' => 'LiteSpeed', 'cloudflare' => 'Cloudflare', 'iis' => 'Microsoft IIS'] as $pattern => $name) {
            if (stripos($server, $pattern) !== false) return $name;
        }
        return $server !== '' ? mb_substr($server, 0, 40) : null;
    }

    private function cms(): ?string {
        foreach ($this->parser->getMetaAll('generator') as $generator) {
            if (preg_match('/^WordPress(?:\.com)?\s*([\d.]+)?/i', $generator, $m)) return trim('WordPress ' . ($m[1] ?? ''));
            foreach (['Joomla', 'Drupal', 'TYPO3', 'Wix', 'Squarespace', 'Webflow', 'Ghost', 'Hugo', 'Jekyll', 'PrestaShop', 'Blogger', 'Moodle', 'Framer'] as $name) {
                if (stripos($generator, $name) !== false) return $name;
            }
        }
        if (SiteUrls::detect('https://' . ($this->host ?: 'localhost') . '/', $this->html, $this->headers)->hasWordPressMarkup) return 'WordPress';
        $rules = [
            'Shopify' => '#Shopify\.theme|cdn\.shopify\.com/s/files#',
            'Squarespace' => '#static1\.squarespace\.com|assets\.squarespace\.com#',
            'Wix' => '#static\.wixstatic\.com|static\.parastorage\.com#',
            'Webflow' => '#data-wf-(?:page|site)=#',
            'Drupal' => '#/sites/(?:default|all)/(?:files|modules|themes)/|data-drupal-#',
            'Joomla' => '#/media/(?:system|jui)/js/#',
            'HubSpot CMS' => '#/hs-fs/hubfs/|name=["\']generator["\'][^>]+HubSpot#',
        ];
        return $this->match($rules)[0] ?? null;
    }

    private function fonts(): array {
        $fonts = [];
        if (preg_match_all('#fonts\.googleapis\.com/css2?\?([^"\'\s>]+)#', $this->html, $m)) {
            $fonts[] = 'Google Fonts';
            foreach ($m[1] as $query) {
                preg_match_all('/(?:^|&)family=([^&]+)/', html_entity_decode($query), $families);
                foreach ($families[1] as $list) {
                    foreach (explode('|', urldecode($list)) as $family) $fonts[] = trim(explode(':', $family)[0]);
                }
            }
        } elseif (str_contains($this->html, 'fonts.gstatic.com/s/')) {
            $fonts[] = 'Google Fonts';
        }
        $fonts = array_merge($fonts, $this->match(self::FONT_SERVICES));
        return array_slice(array_values(array_unique(array_filter($fonts))), 0, 8);
    }

    private function analytics(): array {
        $tools = (new TrackingTools($this->html))->names('analytics', 'retired', 'behavior', 'pixel', 'ads', 'publisher');
        if (TrackingTools::containerUrls($this->html)) $tools[] = 'Google Tag Manager';
        return $tools;
    }

    private function domain(): ?array {
        $info = $this->host === '' ? null : DomainRegistration::lookup($this->host);
        return $info === null ? null : array_diff_key($info, ['status' => 1]);
    }
}
