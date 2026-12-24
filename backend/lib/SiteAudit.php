<?php
/**
 * Revisión de sitio completo: descubre las páginas (menú, enlaces y sitemap),
 * las visita por tandas y agrupa los problemas que se repiten.
 *
 * La auditoría normal mira a fondo una página; esto mira por encima muchas, que
 * es donde aparecen los títulos duplicados, los enlaces rotos y las páginas que
 * Google no puede indexar.
 *
 * Avanza por pasos guiados por el navegador, como el laboratorio de
 * rendimiento: cada step() hace una tanda corta, así funciona en cualquier
 * hosting y se puede retomar si se cierra la pestaña.
 */
final class SiteAudit {

    public const PAGE_LIMITS = [10, 25, 50, 100];

    /** Páginas a la vez: suficiente para ir rápido sin cargar un hosting pequeño. */
    private const BATCH = 4;
    private const LINK_BATCH = 8;
    private const MAX_LINKS = 160;
    private const MAX_SITEMAPS = 12;
    private const MAX_BYTES = 3 * 1024 * 1024;
    private const TIMEOUT = 20;
    private const STALE_SECONDS = 90;
    private const MAX_FAILED_STEPS = 3;
    private const KEEP_DAYS = 180;

    /** Gravedad de cada problema. El texto lo pone la interfaz según el código. */
    public const ISSUES = [
        'broken_page' => 'critical', 'server_error' => 'critical', 'noindex_home' => 'critical', 'title_missing' => 'critical',
        'mixed_content' => 'critical', 'broken_links' => 'critical', 'very_slow' => 'critical',
        'noindex_listed' => 'warning', 'robots_blocked' => 'warning', 'title_duplicate' => 'warning', 'description_missing' => 'warning', 'description_duplicate' => 'warning',
        'h1_missing' => 'warning', 'alt_missing' => 'warning', 'slow' => 'warning', 'redirected' => 'warning', 'canonical_external' => 'warning',
        'viewport_missing' => 'warning', 'unverified' => 'info', 'noindex' => 'info', 'canonical_other' => 'info', 'h1_multiple' => 'info', 'title_long' => 'info',
        'og_missing' => 'info', 'thin_content' => 'info',
    ];

    private const SKIP_PATH = '#/(?:wp-admin|wp-login|wp-json|xmlrpc|feed|comments/feed|cart|carrito|checkout|finalizar-compra|my-account|mi-cuenta|cdn-cgi)(?:/|\.php|$)#i';
    private const SKIP_QUERY = '#(?:^|&)(?:add-to-cart|replytocom|share|orderby|filter_\w+|add_to_wishlist|print|s)=#i';
    private const SKIP_FILE = '#\.(?:jpe?g|png|gif|webp|avif|svg|ico|pdf|zip|rar|docx?|xlsx?|pptx?|mp[34]|webm|mov|css|js|xml|txt|json|woff2?|ttf|apk|exe|dmg)$#i';

    private Database $db;

    public function __construct(?Database $db = null) {
        $this->db = $db ?? Database::getInstance();
    }

    // ─── Panel ─────────────────────────────────────────────────────

    public function create(string $url, int $maxPages): array {
        $now = date('Y-m-d H:i:s');
        $this->db->execute("DELETE FROM site_scans WHERE share_token IS NULL AND created_at < ?", [$this->db->nowMinus(self::KEEP_DAYS * 86400)]);
        $this->db->execute(
            "INSERT INTO site_scans (url, domain, status, max_pages, created_at, updated_at) VALUES (?, ?, 'pending', ?, ?, ?)",
            [$url, Project::domainFromUrl($url), in_array($maxPages, self::PAGE_LIMITS, true) ? $maxPages : 25, $now, $now]
        );
        return $this->get((int) $this->db->lastInsertId()) ?? [];
    }

    public function all(int $limit = 50): array {
        return array_map(fn($r) => $this->publicRow($r), $this->db->query(
            "SELECT id, url, domain, status, max_pages, pages_done, pages_total, share_token, error, created_at, result FROM site_scans ORDER BY id DESC LIMIT " . max(1, min(200, $limit))
        ));
    }

    public function get(int $id): ?array {
        $r = $this->db->queryOne("SELECT * FROM site_scans WHERE id = ?", [$id]);
        return $r ? $this->publicRow($r, true) : null;
    }

    public function getShared(string $token): ?array {
        if (!preg_match('/^[0-9a-f]{40}$/', $token)) return null;
        $r = $this->db->queryOne("SELECT * FROM site_scans WHERE share_token = ? AND status = 'completed'", [$token]);
        if (!$r) return null;
        $row = $this->publicRow($r, true);
        unset($row['id'], $row['shareToken'], $row['error']);
        return $row;
    }

    public function share(int $id, bool $enable): ?array {
        $r = $this->db->queryOne("SELECT share_token FROM site_scans WHERE id = ?", [$id]);
        if (!$r) return null;
        $this->db->execute("UPDATE site_scans SET share_token = ? WHERE id = ?", [$enable ? ($r['share_token'] ?: bin2hex(random_bytes(20))) : null, $id]);
        return $this->get($id);
    }

    public function delete(int $id): void {
        $this->db->execute("DELETE FROM site_scans WHERE id = ?", [$id]);
    }

    private function publicRow(array $r, bool $full = false): array {
        $result = !empty($r['result']) ? JsonStore::decode($r['result']) : null;
        return [
            'id' => (int) $r['id'], 'url' => $r['url'], 'domain' => $r['domain'], 'status' => $r['status'],
            'maxPages' => (int) $r['max_pages'], 'pagesDone' => (int) $r['pages_done'], 'pagesTotal' => (int) $r['pages_total'],
            'shareToken' => $r['share_token'], 'error' => $r['error'], 'createdAt' => $r['created_at'],
            'summary' => $result['summary'] ?? null,
        ] + ($full ? ['result' => $result] : []);
    }

    // ─── Motor ─────────────────────────────────────────────────────

    /** Hace la siguiente tanda si nadie más la está haciendo. */
    public function step(int $id): ?array {
        $row = $this->db->queryOne("SELECT status FROM site_scans WHERE id = ?", [$id]);
        if (!$row) return null;
        if (in_array($row['status'], ['completed', 'failed'], true)) return $this->get($id);

        $claimed = $this->db->execute(
            "UPDATE site_scans SET status = 'running', attempts = attempts + 1, updated_at = ?
             WHERE id = ? AND (status = 'pending' OR (status = 'running' AND updated_at < ?))",
            [date('Y-m-d H:i:s'), $id, $this->db->nowMinus(self::STALE_SECONDS)]
        );
        if ($claimed < 1) return $this->get($id);

        @set_time_limit(120);
        @ignore_user_abort(true);
        $row = $this->db->queryOne("SELECT * FROM site_scans WHERE id = ?", [$id]);
        try {
            // attempts vuelve a 0 en cada tanda que termina: si se acumula, el
            // hosting está matando el proceso siempre en el mismo punto.
            if ((int) $row['attempts'] > self::MAX_FAILED_STEPS) throw new RuntimeException(Translator::t('admin_api.site_audit.server_timeout'));
            $state = JsonStore::decode((string) $row['state']) ?: $this->discover($row['url'], (int) $row['max_pages']);
            if ($row['state'] !== null) $state = $state['queue'] ? $this->visit($state) : $this->checkLinks($state);
            $this->store($id, $state);
        } catch (Throwable $e) {
            if (!$e instanceof RuntimeException || $e instanceof PDOException) {
                Logger::error("SiteAudit #$id: " . $e->getMessage());
                $e = new RuntimeException(Translator::t('api.common.internal_error'));
            }
            $this->db->execute("UPDATE site_scans SET status = 'failed', error = ?, state = NULL, updated_at = ? WHERE id = ?", [$e->getMessage(), date('Y-m-d H:i:s'), $id]);
        }
        return $this->get($id);
    }

    private function store(int $id, array $state): void {
        $finished = !$state['queue'] && !$state['links'];
        $this->db->execute(
            "UPDATE site_scans SET status = ?, attempts = 0, pages_done = ?, pages_total = ?, state = ?, result = ?, updated_at = ? WHERE id = ?",
            [
                $finished ? 'completed' : 'pending', count($state['pages']), count($state['pages']) + count($state['queue']),
                $finished ? null : JsonStore::encode($state), $finished ? JsonStore::encode(self::summarize($state)) : null,
                date('Y-m-d H:i:s'), $id,
            ]
        );
    }

    /** Portada, robots.txt y sitemaps: de ahí sale la lista de páginas. */
    private function discover(string $url, int $max): array {
        $home = PageLoader::load($url);
        $base = $home['finalUrl'];
        $origin = parse_url($base, PHP_URL_SCHEME) . '://' . parse_url($base, PHP_URL_HOST) . (parse_url($base, PHP_URL_PORT) ? ':' . parse_url($base, PHP_URL_PORT) : '');
        $state = [
            'host' => (string) parse_url($base, PHP_URL_HOST), 'robots' => '', 'queue' => [], 'pages' => [], 'links' => [], 'from' => [],
            'broken' => [], 'checked' => 0, 'soft404' => false, 'found' => 0, 'sitemap' => [],
        ];

        $robots = Fetcher::get("$origin/robots.txt", 10);
        $state['robots'] = RobotsTxt::isValid($robots) ? substr($robots['body'], 0, 60000) : '';
        [$listed, $total] = $this->sitemapUrls($origin, (new RobotsTxt($state['robots']))->sitemaps, $state['host']);
        $state['sitemap'] = array_fill_keys(array_slice(array_map([self::class, 'key'], $listed), 0, 3000), 1);
        $probe = Fetcher::get(PageLoader::missingUrl($origin), 10);
        $state['soft404'] = $probe['statusCode'] === 200;

        $parser = (new HtmlParser())->loadHtml($home['body']);
        // Primero lo que el propio sitio enlaza desde su portada: es lo importante.
        $candidates = [$base];
        foreach ($parser->getLinks() as $l) $candidates[] = $this->internal($base, $l['href'], $state['host']);
        // Después el sitemap, que ya viene repartido: con 2.000 productos y 8
        // páginas no deben salir solo productos.
        array_push($candidates, ...$listed);

        $seen = [];
        foreach ($candidates as $c) {
            if ($c === null || isset($seen[self::key($c)])) continue;
            $seen[self::key($c)] = true;
            if (count($state['queue']) < $max) $state['queue'][] = $c;
        }
        $state['found'] = max(count($seen), $total);
        return $state;
    }

    private function visit(array $state): array {
        $batch = array_splice($state['queue'], 0, self::BATCH);
        $robots = new RobotsTxt($state['robots']);
        foreach (Fetcher::multiGet($batch, self::TIMEOUT, true, self::MAX_BYTES) as $i => $res) {
            [$page, $links] = self::inspect($batch[$i], $res, $robots, isset($state['sitemap'][self::key($batch[$i])]));
            $n = count($state['pages']);
            $state['pages'][] = $page;
            foreach ($links as $href) {
                $link = $this->internal($page['finalUrl'], $href, $state['host'], true);
                if ($link === null) continue;
                $k = self::key($link);
                if (!isset($state['from'][$k])) $state['from'][$k] = ['url' => $link, 'pages' => []];
                if (count($state['from'][$k]['pages']) < 20 && !in_array($n, $state['from'][$k]['pages'], true)) $state['from'][$k]['pages'][] = $n;
            }
        }
        if (!$state['queue']) {
            // Quedan los enlaces a páginas que no se visitaron. Primero los más repetidos.
            foreach ($state['pages'] as $p) {
                if (in_array($p['status'], [404, 410], true) || $p['status'] >= 500) $state['broken'][self::key($p['url'])] = $p['status'];
                $visited[self::key($p['url'])] = true;
            }
            $rest = array_diff_key($state['from'], $visited ?? []);
            uasort($rest, fn($a, $b) => count($b['pages']) <=> count($a['pages']));
            $state['links'] = array_slice(array_column($rest, 'url'), 0, self::MAX_LINKS);
            $state['checked'] = count($state['links']) + count($state['pages']);
        }
        return $state;
    }

    private function checkLinks(array $state): array {
        $batch = array_splice($state['links'], 0, self::LINK_BATCH * 3);
        foreach (array_chunk($batch, self::LINK_BATCH) as $chunk) {
            foreach (Fetcher::multiGet($chunk, 10, true, 2048) as $i => $res) {
                $code = $res['statusCode'];
                // 401, 403 o 429 suelen ser un firewall, no una página rota.
                if (in_array($code, [404, 410], true) || ($code >= 500 && $code !== 503)) $state['broken'][self::key($chunk[$i])] = $code;
            }
        }
        return $state;
    }

    // ─── Una página ────────────────────────────────────────────────

    /** @return array{0:array, 1:string[]} Ficha de la página y sus enlaces. */
    public static function inspect(string $url, array $res, RobotsTxt $robots, bool $inSitemap): array {
        $status = $res['statusCode'];
        $page = [
            'url' => $url, 'finalUrl' => $res['finalUrl'] ?: $url, 'status' => $status, 'title' => '', 'description' => '',
            'words' => 0, 'images' => 0, 'imagesNoAlt' => 0, 'ttfb' => (int) round($res['ttfb'] ?? 0), 'kb' => (int) round(strlen($res['body']) / 1024),
            'inSitemap' => $inSitemap, 'issues' => [],
        ];
        $add = function (string $code, mixed $value = null) use (&$page) { $page['issues'][$code] = $value ?? true; };

        $blocked = $status === 0 || PageLoader::blockedBy($status, $res['headers'], $res['body']) !== null || in_array($status, [401, 403, 429, 503], true);
        if ($blocked) {
            $add('unverified', $status);
            return [$page, []];
        }
        if ($status >= 500) { $add('server_error', $status); return [$page, []]; }
        if ($status >= 400) { $add('broken_page', $status); return [$page, []]; }
        $type = strtolower($res['headers']['content-type'] ?? 'text/html');
        if (!str_contains($type, 'html')) return [$page, []];

        $html = PageLoader::toUtf8($res['body'], $res['headers']['content-type'] ?? '');
        $p = (new HtmlParser())->loadHtml($html);
        $page['title'] = mb_substr((string) $p->getTitle(), 0, 200);
        $page['description'] = mb_substr(trim((string) $p->getMeta('description')), 0, 400);
        $page['words'] = $p->getWordCount();
        $final = $page['finalUrl'];

        // Con barra final o sin ella, http→https o www es normal; ir a otra ruta, no.
        if (self::key($url) !== self::key($final)) $add('redirected', $final);

        $directives = strtolower(implode(',', [...$p->getMetaAll('robots'), ...$p->getMetaAll('googlebot'), (string) ($res['headers']['x-robots-tag'] ?? '')]));
        if (preg_match('/\b(?:noindex|none)\b/', $directives)) {
            // Una página de gracias con noindex está bien; la portada o una que se
            // anuncia en el sitemap, no.
            $add(trim(parse_url($final, PHP_URL_PATH) ?? '', '/') === '' ? 'noindex_home' : ($inSitemap ? 'noindex_listed' : 'noindex'));
        }
        if (!$robots->allowsGoogle((parse_url($final, PHP_URL_PATH) ?: '/') . (($q = parse_url($final, PHP_URL_QUERY)) ? "?$q" : ''))) $add('robots_blocked');

        if ($page['title'] === '') $add('title_missing');
        elseif (mb_strlen($page['title']) > 65) $add('title_long', mb_strlen($page['title']));
        if ($page['description'] === '') $add('description_missing');
        $h1 = count(array_filter($p->getHeadings(), fn($h) => $h['level'] === 1 && $h['text'] !== ''));
        if ($h1 === 0) $add('h1_missing');
        elseif ($h1 > 1) $add('h1_multiple', $h1);
        if (!$p->getViewport()) $add('viewport_missing');
        if (!$p->getMeta('og:image')) $add('og_missing');
        if ($page['words'] < 120) $add('thin_content', $page['words']);

        $canonical = $p->getLinkByRel('canonical');
        $canonical = $canonical ? PageResources::absolute($final, $canonical) : null;
        if ($canonical && self::key($canonical) !== self::key($final)) {
            $same = DomainName::sameSite((string) parse_url($canonical, PHP_URL_HOST), (string) parse_url($final, PHP_URL_HOST));
            $add($same ? 'canonical_other' : 'canonical_external', $canonical);
        }

        $images = array_filter($p->getImages(), fn($i) => !$i['inNoscript']);
        $page['images'] = count($images);
        $page['imagesNoAlt'] = count(array_filter($images, fn($i) => !$i['hasAlt']));
        if ($page['imagesNoAlt'] > 0) $add('alt_missing', $page['imagesNoAlt']);

        if (str_starts_with($final, 'https://')) {
            $mixed = [];
            foreach ($p->getScripts() as $s) $mixed[] = $s['src'] ?? '';
            foreach ($p->getStylesheets() as $s) $mixed[] = $s['href'] ?? '';
            foreach ($images as $i) $mixed[] = $i['src'];
            $mixed = array_values(array_unique(array_filter($mixed, fn($m) => stripos((string) $m, 'http://') === 0)));
            if ($mixed) $add('mixed_content', array_slice($mixed, 0, 3));
        }
        if ($page['ttfb'] > 1800) $add('very_slow', $page['ttfb']);
        elseif ($page['ttfb'] > 800) $add('slow', $page['ttfb']);

        return [$page, array_values(array_unique(array_column($p->getLinks(), 'href')))];
    }

    // ─── Resumen ───────────────────────────────────────────────────

    public static function summarize(array $state): array {
        $pages = $state['pages'];
        // Las copias que apuntan a otra página con canonical no son duplicados.
        foreach (['title', 'description'] as $field) {
            $groups = [];
            foreach ($pages as $i => $p) {
                if ($p[$field] === '' || isset($p['issues']['canonical_other']) || isset($p['issues']['redirected']) || preg_grep('/^noindex/', array_keys($p['issues']))) continue;
                $groups[mb_strtolower($p[$field])][] = $i;
            }
            foreach ($groups as $group) {
                if (count($group) > 1) foreach ($group as $i) $pages[$i]['issues']["{$field}_duplicate"] = count($group);
            }
        }
        $broken = [];
        foreach ($state['broken'] as $k => $code) {
            $from = $state['from'][$k] ?? null;
            if (!$from) continue;
            $broken[] = ['url' => $from['url'], 'status' => $code, 'pages' => $from['pages']];
            foreach ($from['pages'] as $i) $pages[$i]['issues']['broken_links'] = ($pages[$i]['issues']['broken_links'] ?? 0) + 1;
        }
        usort($broken, fn($a, $b) => count($b['pages']) <=> count($a['pages']));

        $issues = [];
        $rank = ['critical' => 0, 'warning' => 1, 'info' => 2];
        $clean = 0;
        $ttfb = [];
        foreach ($pages as $i => &$p) {
            uksort($p['issues'], fn($a, $b) => $rank[self::ISSUES[$a]] <=> $rank[self::ISSUES[$b]]);
            $worst = 'good';
            foreach ($p['issues'] as $code => $value) {
                $issues[$code][] = $i;
                if (self::ISSUES[$code] === 'critical') $worst = 'critical';
                elseif (self::ISSUES[$code] === 'warning' && $worst === 'good') $worst = 'warning';
            }
            $p['level'] = isset($p['issues']['unverified']) ? 'unknown' : $worst;
            if ($p['level'] === 'good') $clean++;
            if ($p['status'] === 200) $ttfb[] = $p['ttfb'];
        }
        unset($p);
        $list = [];
        foreach ($issues as $code => $where) $list[] = ['code' => $code, 'level' => self::ISSUES[$code], 'pages' => $where];
        usort($list, fn($a, $b) => [$rank[$a['level']], -count($a['pages'])] <=> [$rank[$b['level']], -count($b['pages'])]);
        sort($ttfb);

        return [
            'summary' => [
                'pages' => count($pages), 'found' => $state['found'], 'clean' => $clean,
                'critical' => count(array_filter($pages, fn($p) => $p['level'] === 'critical')),
                'warning' => count(array_filter($pages, fn($p) => $p['level'] === 'warning')),
                'unverified' => count(array_filter($pages, fn($p) => $p['level'] === 'unknown')),
                'brokenLinks' => count($broken), 'linksChecked' => $state['checked'],
                'medianTtfb' => $ttfb ? $ttfb[intdiv(count($ttfb), 2)] : null,
                'hasSitemap' => (bool) $state['sitemap'], 'soft404' => $state['soft404'],
            ],
            'issues' => $list,
            'pages' => $pages,
            'broken' => array_slice($broken, 0, 100),
        ];
    }

    // ─── Direcciones ───────────────────────────────────────────────

    /** Enlace interno listo para visitar, o null si no es una página del sitio. */
    private function internal(string $base, string $href, string $host, bool $anyPage = false): ?string {
        $href = trim($href);
        if ($href === '' || $href[0] === '#' || preg_match('/^(?:mailto|tel|javascript|data|whatsapp|sms):/i', $href)) return null;
        $url = PageResources::absolute($base, $href);
        if ($url === null) return null;
        $url = explode('#', $url)[0];
        $h = (string) parse_url($url, PHP_URL_HOST);
        if (self::bareHost($h) !== self::bareHost($host)) return null;
        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $query = (string) parse_url($url, PHP_URL_QUERY);
        if (preg_match(self::SKIP_PATH, $path) || preg_match(self::SKIP_QUERY, $query)) return null;
        // Un PDF roto también es un enlace roto, pero no es una página que revisar.
        if (!$anyPage && preg_match(self::SKIP_FILE, $path)) return null;
        return $url;
    }

    /** La misma página escrita de varias formas cuenta una vez. */
    public static function key(string $url): string {
        $p = parse_url($url);
        $raw = $p['path'] ?? '/';
        $path = rawurldecode($raw);
        // Una dirección en otra codificación (/caf%E9) se queda como está escrita:
        // descodificada no se puede guardar en JSON y se perdía por dónde iba.
        $path = rtrim(mb_check_encoding($path, 'UTF-8') ? $path : $raw, '/');
        parse_str($p['query'] ?? '', $q);
        foreach (array_keys($q) as $k) if (preg_match('/^(?:utm_|fbclid|gclid|msclkid|_ga)/', (string) $k)) unset($q[$k]);
        ksort($q);
        return self::bareHost($p['host'] ?? '') . $path . ($q ? '?' . http_build_query($q) : '');
    }

    private static function bareHost(string $h): string {
        return preg_replace('/^www\./', '', strtolower($h));
    }

    /**
     * Direcciones de los sitemaps, agrupadas por archivo.
     * @return array{0:string[], 1:int} Muestra y total encontrado.
     */
    private function sitemapUrls(string $origin, array $declared, string $host): array {
        $pending = $declared ?: ["$origin/sitemap.xml", "$origin/sitemap_index.xml", "$origin/wp-sitemap.xml"];
        $isGuess = !$declared;
        $groups = [];
        $total = 0;
        $read = 0;
        $seen = [];
        while ($pending && $read < self::MAX_SITEMAPS) {
            $batch = array_slice($pending, 0, self::BATCH);
            $pending = array_slice($pending, self::BATCH);
            $batch = array_values(array_filter($batch, function ($u) use ($host, &$seen) {
                $ok = self::bareHost((string) parse_url($u, PHP_URL_HOST)) === self::bareHost($host) && !isset($seen[$u]);
                $seen[$u] = true;
                return $ok;
            }));
            foreach ($batch ? Fetcher::multiGet($batch, 12, true, self::MAX_BYTES) : [] as $i => $res) {
                $read++;
                $body = SeoTechnicalChecker::sitemapBody($res);
                if ($body === null || !preg_match_all('#<(?:\w+:)?loc>\s*+(?:<!\[CDATA\[)?([^<\]]*+)(?:\]\]>)?\s*+</(?:\w+:)?loc>#i', $body, $m)) continue;
                $locs = array_map(fn($u) => html_entity_decode(trim($u), ENT_QUOTES | ENT_XML1, 'UTF-8'), $m[1]);
                if (preg_match('/<(?:\w+:)?sitemapindex[\s>]/i', $body)) {
                    // Páginas y entradas antes que etiquetas, categorías o autores.
                    usort($locs, fn($a, $b) => preg_match('/tag|category|author|taxonom/i', $a) <=> preg_match('/tag|category|author|taxonom/i', $b));
                    // El índice ya dice cuáles son: no hace falta seguir adivinando.
                    $pending = $isGuess ? $locs : [...$pending, ...$locs];
                    $isGuess = false;
                    continue;
                }
                $urls = array_values(array_filter(array_map(fn($u) => $this->internal($origin, $u, $host), $locs)));
                $total += count($urls);
                if ($urls) $groups[] = array_slice($urls, 0, 1000);
            }
        }
        return [self::interleave($groups), $total];
    }

    /** Alterna direcciones de cada sitemap en vez de agotar el primero. */
    private static function interleave(array $groups): array {
        $out = [];
        for ($i = 0; $i < 1000; $i++) {
            foreach ($groups as $g) if (isset($g[$i])) $out[] = $g[$i];
        }
        return $out;
    }
}
