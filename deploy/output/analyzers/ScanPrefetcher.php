<?php
/**
 * Descarga de una vez, en paralelo, todo lo que van a pedir los analyzers.
 *
 * Cada analyzer declara qué necesita y luego lo pide como siempre: lo
 * encuentra en el memo del scan. Si aquí falta algo no se rompe nada, solo
 * tarda un poco más. PageSpeed queda fuera a propósito: mediría el sitio
 * mientras lo cargamos nosotros.
 */

class ScanPrefetcher {
    public static function run(SiteUrls $urls, string $url, string $html): void {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $parser = (new HtmlParser())->loadHtml($html);
        $isWordPress = $urls->hasWordPressMarkup;
        $requests = [];
        $add = function (array $list, bool $follow, ?int $maxBytes = null, int $timeout = 8) use (&$requests): void {
            foreach ($list as $address) $requests[] = ['url' => $address, 'follow' => $follow, 'maxBytes' => $maxBytes, 'timeout' => $timeout];
        };

        // Servicios externos
        $specs = [WpCoreVersion::spec(), ...SecurityReputationChecker::dnsSpecs($host), ...array_values(InfrastructureAnalyzer::specs($host))];
        if ($isWordPress) {
            foreach (WpExtensions::pluginSlugs($urls) as $slug) array_push($specs, WpExtensions::pluginInfoSpec($slug), VulnerabilityFeed::spec('plugin', $slug));
            foreach (WpExtensions::themeSlugs($urls) as $slug) array_push($specs, WpExtensions::themeInfoSpec($slug), VulnerabilityFeed::spec('theme', $slug));
        }
        $add(RemoteJson::pending($specs), true, null, 6);
        $add(TrackingTools::containerUrls($urls->html), true);

        // Páginas y archivos normales del sitio
        $add([PageLoader::missingUrl($urls->origin)], false, 65536);
        $add(WordPressDetector::requests($urls), true);
        $add(SecurityTransportChecker::requests($urls), true);
        $add(PageHealthAnalyzer::requests($url), true);
        $add(SeoOnPageChecker::requests($urls->origin), true);
        $add(SeoTechnicalChecker::requests($urls->origin), true, SeoTechnicalChecker::MAX_BYTES);
        $add(MobileAnalyzer::stylesheets($url, $parser), true, MobileAnalyzer::CSS_BYTES);
        $add(array_column((new PageResources($url, $parser))->sample(), 'url'), true, PageHealthAnalyzer::RESOURCE_BYTES);
        if ($isWordPress) {
            $add(WpExposureChecker::requests($urls), false);
            $add(WpExtensions::siteRequests($urls), false, WpExtensions::README_BYTES);
            $add(SecurityWpChecker::folderRequests($urls), true, SecurityWpChecker::FILE_BYTES);
            $add(SecurityWpChecker::fileRequests($urls), false, SecurityWpChecker::FILE_BYTES);
        }
        Fetcher::prefetch($requests);

        // Al final las que un firewall puede tomar por un ataque: si bloquea
        // nuestra IP, el resto del informe ya está descargado.
        $requests = [];
        $add(array_values(SecurityTransportChecker::sourceUrls($urls)), false, SecurityTransportChecker::SOURCE_BYTES, 5);
        if ($isWordPress) {
            $add(array_values(WpExposureChecker::sensitiveUrls($urls)), false, WpExposureChecker::SAMPLE_BYTES, 5);
            $add(array_values(SecurityWpChecker::installerUrls($urls)), false, SecurityWpChecker::INSTALLER_BYTES, 5);
        }
        Fetcher::prefetch($requests);
    }
}
