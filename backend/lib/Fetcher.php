<?php
/**
 * Wrapper seguro de cURL para peticiones HTTP externas.
 *
 * - Anti-SSRF: cada URL (y cada redirect) se valida y la IP resuelta se fija
 *   en la conexión, así que un cambio de DNS a mitad de camino no sirve.
 * - Tope de tamaño sobre los bytes YA descomprimidos: una respuesta gzip
 *   pequeña que se expande a cientos de MB se corta igual.
 * - Todas las peticiones pasan por el mismo motor paralelo (curl_multi), que
 *   reutiliza conexiones y limita cuántas van a la vez al mismo host.
 */

class Fetcher {
    /** Servicios que solo contestan si se pide su formato exacto. */
    private const ACCEPT = ['cloudflare-dns.com' => 'application/dns-json'];

    private const USER_AGENT = 'ImaginaAudit/1.0 (+https://imaginawp.com)';
    private const MAX_REDIRECTS = 5;
    private const MAX_RESPONSE_SIZE = 5 * 1024 * 1024; // 5MB descomprimidos
    /** Las respuestas de PageSpeed son JSON grandes y vienen de Google. */
    private const MAX_API_RESPONSE_SIZE = 20 * 1024 * 1024;
    private const DEFAULT_TIMEOUT = 10;

    /** Peticiones simultáneas en total y contra un mismo host. */
    private const MAX_PARALLEL = 24;
    private const MAX_PER_HOST = 8;

    /** Tope de memoria del memo por scan. Lo que no cabe se vuelve a pedir. */
    private const MAX_SCAN_CACHE_BYTES = 32 * 1024 * 1024;

    /**
     * Memo por scan. Varios analyzers piden las mismas URLs; con esto cada
     * una se descarga una sola vez. Se vacía al empezar y terminar el scan.
     */
    private static array $scanCache = [];
    private static int $scanCacheBytes = 0;
    private static bool $scanActive = false;

    /** Hosts del sitio auditado cuyo certificado falló: host → motivo. */
    private static array $insecureHosts = [];

    /** host → IP pública validada, durante el scan. */
    private static array $dnsCache = [];

    private static ?CurlMultiHandle $multi = null;

    /** @var callable|null Sustituye la red en las pruebas automáticas. */
    private static $transport = null;

    /** Empieza un scan: nada del anterior sobrevive. */
    public static function clearScanCache(): void {
        self::$scanCache = [];
        self::$scanCacheBytes = 0;
        self::$insecureHosts = [];
        self::$dnsCache = [];
        self::$scanActive = true;
        self::closeMulti();
    }

    /** Termina el scan: libera memoria, conexiones y excepciones de certificado. */
    public static function endScan(): void {
        self::clearScanCache();
        self::$scanActive = false;
    }

    /**
     * Sustituye la red por una función — solo para pruebas.
     * Firma: fn(string $method, string $url): ?array con statusCode, headers,
     * body y, opcionalmente, error / errorMessage / ttfb / httpVersion.
     */
    public static function setTransport(?callable $transport): void {
        self::$transport = $transport;
        self::clearScanCache();
        self::$scanActive = $transport !== null;
    }

    public static function isFaked(): bool {
        return self::$transport !== null;
    }

    /**
     * Permite seguir auditando un host cuyo certificado es inválido. Solo debe
     * llamarse para el sitio auditado y después de un error de certificado:
     * el resto de validaciones (anti-SSRF incluida) siguen activas.
     */
    public static function allowInvalidCertificate(string $host, string $reason): void {
        self::$insecureHosts[strtolower($host)] = $reason;
        self::$scanCache = [];
        self::$scanCacheBytes = 0;
    }

    /** Motivo del error de certificado del host, o null si no hubo. */
    public static function certificateError(string $host): ?string {
        return self::$insecureHosts[strtolower($host)] ?? null;
    }

    /**
     * ¿Estas respuestas permiten decir que un archivo NO está? Un 429, un 5xx o
     * un corte no prueban nada; deben contestar de verdad al menos la mitad.
     */
    public static function conclusive(array ...$responses): bool {
        $valid = array_filter($responses, fn($r) => $r['statusCode'] > 0 && $r['statusCode'] !== 429 && $r['statusCode'] < 500);
        return $valid !== [] && count($valid) * 2 >= count($responses);
    }

    /** ¿El resultado falló por el certificado del sitio (y no por la red)? */
    public static function isCertificateError(array $result): bool {
        // 51/60: certificado no válido para el host o cadena no verificable.
        return ($result['statusCode'] ?? 0) === 0 && in_array($result['error'] ?? 0, [51, 60], true);
    }

    /**
     * Resultado de un fetch
     */
    public static function createResult(
        int $statusCode,
        array $headers,
        string $body,
        string $finalUrl,
        float $responseTime,
        string $httpVersion = '',
        array $extra = []
    ): array {
        return [
            'statusCode' => $statusCode,
            'headers' => $headers,
            'body' => $body,
            'finalUrl' => $finalUrl,
            'responseTime' => $responseTime,
            'httpVersion' => $httpVersion,
            // Tiempo hasta el primer byte, sin contar DNS ni conexión (ms)
            'ttfb' => $extra['ttfb'] ?? $responseTime,
            // Código y mensaje de cURL cuando statusCode es 0
            'error' => $extra['error'] ?? 0,
            'errorMessage' => $extra['errorMessage'] ?? '',
            // true si se cortó en el maxBytes que pidió el caller
            'truncated' => $extra['truncated'] ?? false,
            // Saltos previos: [['url' => ..., 'status' => ...], ...]
            'redirects' => $extra['redirects'] ?? [],
        ];
    }

    /**
     * Realiza un GET request
     * @param string $url URL a consultar
     * @param int $timeout Timeout en segundos
     * @param bool $followRedirects Si debe seguir redirecciones
     * @param int $retries Número de reintentos
     * @param int|null $maxBytes Si se indica, corta ahí y devuelve lo recibido
     *   con truncated=true. Sin él, pasarse del tope general es un error.
     * @return array Resultado del fetch
     */
    public static function get(
        string $url,
        int $timeout = self::DEFAULT_TIMEOUT,
        bool $followRedirects = true,
        int $retries = 1,
        ?int $maxBytes = null
    ): array {
        $attempts = 1 + max(0, $retries);
        for ($attempt = 1; ; $attempt++) {
            $result = self::multiGet(['r' => $url], $timeout, $followRedirects, $maxBytes)['r'];
            if ($result['statusCode'] > 0 || $attempt >= $attempts || !self::isRetryable($result)) {
                return $result;
            }
            self::forget($url, $followRedirects);
            if (self::$transport === null) usleep(500000);
        }
    }

    /**
     * Realiza un HEAD request
     */
    public static function head(string $url, int $timeout = 5): array {
        return self::runBatch(['r' => self::job('HEAD', $url, null, $timeout, false, null)])['r'];
    }

    /**
     * Realiza un POST request: un array se envía como JSON y un texto como XML.
     */
    public static function post(string $url, array|string $data, int $timeout = self::DEFAULT_TIMEOUT): array {
        $job = self::job('POST', $url, is_array($data) ? (string) json_encode($data) : $data, $timeout, true, null);
        $job['type'] = is_array($data) ? 'application/json' : 'text/xml';
        $result = self::runBatch(['r' => $job])['r'];
        if ($result['statusCode'] === 0 && self::isRetryable($result)) {
            if (self::$transport === null) usleep(500000);
            $result = self::runBatch(['r' => $job])['r'];
        }
        return $result;
    }

    /**
     * Realiza múltiples GET en paralelo. Preserva las claves de entrada y
     * comparte memo con get(): lo ya descargado en este scan no se repite.
     *
     * @param array $urls Mapa clave → URL
     * @param int $timeout Timeout por petición en segundos
     * @return array Mapa clave → resultado (mismo shape que get())
     */
    public static function multiGet(
        array $urls,
        int $timeout = 30,
        bool $followRedirects = false,
        ?int $maxBytes = null
    ): array {
        $results = [];
        $jobs = [];
        $sameUrl = [];

        foreach ($urls as $key => $url) {
            $cached = self::recall($url, $followRedirects, $maxBytes);
            if ($cached !== null) {
                $results[$key] = $cached;
            } elseif (isset($sameUrl[$url])) {
                $sameUrl[$url][] = $key;
            } else {
                $sameUrl[$url] = [$key];
                $jobs[$key] = self::job('GET', $url, null, $timeout, $followRedirects, $maxBytes);
            }
        }

        foreach (self::runBatch($jobs) as $key => $result) {
            $url = $jobs[$key]['url'];
            self::remember($url, $followRedirects, $maxBytes, $result);
            foreach ($sameUrl[$url] as $k) $results[$k] = $result;
        }

        // Mismo orden de claves que la entrada
        $ordered = [];
        foreach ($urls as $key => $_) $ordered[$key] = $results[$key];
        return $ordered;
    }

    /**
     * Descarga en un solo lote peticiones de distinto tipo y las deja en el
     * memo. Quien después las pida con get() o multiGet() las recibe al instante.
     *
     * @param array $requests Lista de ['url', 'follow' => bool, 'maxBytes' => ?int, 'timeout' => int]
     */
    public static function prefetch(array $requests): void {
        if (!self::$scanActive) return;
        $jobs = [];
        foreach ($requests as $r) {
            $key = "{$r['url']}|" . (int) $r['follow'];
            // Pedida dos veces con topes distintos: vale el mayor.
            if (isset($jobs[$key]) && ($jobs[$key]['maxBytes'] ?? PHP_INT_MAX) >= ($r['maxBytes'] ?? PHP_INT_MAX)) continue;
            if (self::recall($r['url'], $r['follow'], $r['maxBytes']) !== null) continue;
            $jobs[$key] = self::job('GET', $r['url'], null, $r['timeout'], $r['follow'], $r['maxBytes']);
        }
        foreach (self::runBatch($jobs) as $key => $result) {
            self::remember($jobs[$key]['url'], $jobs[$key]['follow'], $jobs[$key]['maxBytes'], $result);
        }
    }

    // ─── Memo por scan ─────────────────────────────────────────────

    private static function recall(string $url, bool $follow, ?int $maxBytes): ?array {
        // Fuera de un scan (p. ej. mediciones repetidas) cada petición es nueva.
        if (!self::$scanActive) return null;
        $entry = self::$scanCache["$url|" . (int) $follow] ?? null;
        if ($entry === null) return null;
        // Una respuesta cortada solo sirve a quien pide igual o menos.
        if ($entry['result']['truncated'] && ($maxBytes === null || $maxBytes > $entry['limit'])) return null;
        // Y un "demasiado grande" no vale para quien acepta la respuesta cortada.
        if ($entry['result']['error'] === CURLE_FILESIZE_EXCEEDED && $maxBytes !== null) return null;
        return $entry['result'];
    }

    private static function remember(string $url, bool $follow, ?int $maxBytes, array $result): void {
        // También se guardan los fallos: repetir una URL que ya agotó su
        // timeout solo suma espera.
        if (!self::$scanActive) return;
        $size = strlen($result['body']);
        if (self::$scanCacheBytes + $size > self::MAX_SCAN_CACHE_BYTES) return;
        self::forget($url, $follow);
        self::$scanCacheBytes += $size;
        self::$scanCache["$url|" . (int) $follow] = ['limit' => $maxBytes ?? self::MAX_RESPONSE_SIZE, 'result' => $result];
    }

    /** Olvida lo recordado de una URL para poder pedirla otra vez en el mismo scan. */
    public static function forgetUrl(string $url): void {
        self::forget($url, true);
        self::forget($url, false);
    }

    private static function forget(string $url, bool $follow): void {
        $key = "$url|" . (int) $follow;
        if (!isset(self::$scanCache[$key])) return;
        self::$scanCacheBytes -= strlen(self::$scanCache[$key]['result']['body']);
        unset(self::$scanCache[$key]);
    }

    // ─── Motor paralelo ────────────────────────────────────────────

    private static function job(string $method, string $url, ?string $body, int $timeout, bool $follow, ?int $maxBytes): array {
        return [
            'method' => $method, 'url' => $url, 'body' => $body,
            'timeout' => $timeout, 'follow' => $follow, 'maxBytes' => $maxBytes,
            'redirects' => [],
        ];
    }

    /** Solo se reintentan fallos de red, no los que darán siempre lo mismo. */
    private static function isRetryable(array $result): bool {
        // 0 = bloqueada por SSRF/DNS, 51/60 = certificado, 63 = demasiado grande
        return !in_array($result['error'], [0, 51, 60, 63], true);
    }

    /**
     * Ejecuta un lote de peticiones en paralelo.
     *
     * Los redirects se siguen aquí (no con CURLOPT_FOLLOWLOCATION) para
     * re-validar cada destino: evita que evil.com redirija a 127.0.0.1.
     */
    private static function runBatch(array $jobs): array {
        $results = [];
        $queue = [];
        foreach ($jobs as $key => $job) $queue[] = $job + ['key' => $key];
        $active = [];
        $perHost = [];

        while ($queue || $active) {
            foreach ($queue as $i => $job) {
                if (count($active) >= self::MAX_PARALLEL) break;
                $host = strtolower((string) parse_url($job['url'], PHP_URL_HOST));
                if (($perHost[$host] ?? 0) >= self::MAX_PER_HOST) continue;
                unset($queue[$i]);

                $target = self::validateUrlForRequest($job['url']);
                if ($target === null) {
                    $results[$job['key']] = self::createResult(0, [], '', $job['url'], 0, '', [
                        'errorMessage' => 'blocked', 'redirects' => $job['redirects'],
                    ]);
                    continue;
                }
                if (self::$transport !== null) {
                    self::settle($job, self::fakeResponse($job), $queue, $results);
                    continue;
                }
                $state = self::open($job, $target);
                $active[spl_object_id($state->ch)] = ['job' => $job, 'state' => $state, 'host' => $host];
                $perHost[$host] = ($perHost[$host] ?? 0) + 1;
            }
            if (!$active) continue;

            $status = curl_multi_exec(self::multi(), $running);
            $finished = false;
            while ($info = curl_multi_info_read(self::multi())) {
                $finished = true;
                $entry = $active[spl_object_id($info['handle'])];
                unset($active[spl_object_id($info['handle'])]);
                $perHost[$entry['host']]--;
                self::settle($entry['job'], self::close($entry['job'], $entry['state'], $info['result']), $queue, $results);
            }
            if ($status !== CURLM_OK) {
                // Fallo del propio motor: nada de lo que quede activo va a terminar.
                foreach ($active as $entry) {
                    $results[$entry['job']['key']] = self::close($entry['job'], $entry['state'], CURLE_FAILED_INIT);
                }
                $active = [];
                self::closeMulti();
            } elseif (!$finished && $running > 0) {
                curl_multi_select(self::multi(), 0.2);
            }
        }

        return $results;
    }

    /** Guarda el resultado, o vuelve a encolar el trabajo si hay que seguir un redirect. */
    private static function settle(array $job, array $result, array &$queue, array &$results): void {
        $status = $result['statusCode'];
        $location = $result['headers']['location'] ?? '';
        if ($job['follow'] && $status >= 300 && $status < 400 && $location !== '' && count($job['redirects']) < self::MAX_REDIRECTS) {
            $next = self::resolveRedirectUrl($job['url'], $location);
            if ($next !== null) {
                $job['redirects'][] = ['url' => $job['url'], 'status' => $status];
                // Tras un redirect siempre GET: en auditoría leemos, no operamos.
                $queue[] = ['url' => $next, 'method' => 'GET', 'body' => null] + $job;
                return;
            }
        }
        $result['redirects'] = $job['redirects'];
        $results[$job['key']] = $result;
    }

    /** Prepara un handle y lo añade al motor. */
    private static function open(array $job, array $target): object {
        $state = (object) ['ch' => curl_init(), 'headers' => [], 'body' => '', 'full' => false];
        $limit = $job['maxBytes'] ?? self::sizeLimit($target['host']);
        $verify = !isset(self::$insecureHosts[strtolower($target['host'])]);

        $opts = [
            CURLOPT_URL => $job['url'],
            CURLOPT_TIMEOUT => $job['timeout'],
            CURLOPT_CONNECTTIMEOUT => min(5, $job['timeout']),
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
            CURLOPT_ENCODING => '', // Aceptar gzip, deflate, br
            CURLOPT_HTTPHEADER => [
                'Accept: ' . (self::ACCEPT[strtolower($target['host'])] ?? 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'),
                'Accept-Language: es,en;q=0.5',
            ],
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use ($state) {
                self::collectHeader($state->headers, $line);
                return strlen($line);
            },
            // Con WRITEFUNCTION el tope se aplica a lo ya descomprimido.
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use ($state, $limit) {
                $room = $limit - strlen($state->body);
                if (strlen($chunk) > $room) {
                    $state->body .= substr($chunk, 0, $room);
                    $state->full = true;
                    return -1; // aborta la descarga
                }
                $state->body .= $chunk;
                return strlen($chunk);
            },
        ];
        if (defined('CURLOPT_PIPEWAIT')) $opts[CURLOPT_PIPEWAIT] = true; // aprovechar HTTP/2
        if ($target['dnsResolve'] !== null) $opts[CURLOPT_RESOLVE] = [$target['dnsResolve']];
        if ($job['method'] === 'HEAD') $opts[CURLOPT_NOBODY] = true;
        if ($job['method'] === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = (string) $job['body'];
            $opts[CURLOPT_HTTPHEADER] = ["Content-Type: {$job['type']}", "Accept: {$job['type']}"];
        }

        curl_setopt_array($state->ch, $opts);
        curl_multi_add_handle(self::multi(), $state->ch);
        return $state;
    }

    /** Convierte un handle terminado en resultado y lo libera. */
    private static function close(array $job, object $state, int $errno): array {
        $ch = $state->ch;
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $total = round((float) curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000, 2);
        $ttfb = max(0.0, (float) curl_getinfo($ch, CURLINFO_STARTTRANSFER_TIME) - (float) curl_getinfo($ch, CURLINFO_PRETRANSFER_TIME));
        $version = match (curl_getinfo($ch, CURLINFO_HTTP_VERSION)) {
            CURL_HTTP_VERSION_1_0 => '1.0',
            CURL_HTTP_VERSION_2_0 => '2',
            30, 31, 3 => '3',
            default => '1.1',
        };
        $message = $errno !== 0 ? (curl_error($ch) ?: (string) curl_strerror($errno)) : '';
        curl_multi_remove_handle(self::multi(), $ch);
        curl_close($ch);

        $truncated = $state->full && $job['maxBytes'] !== null;
        if ($truncated) {
            $errno = 0;
            $message = '';
        } elseif ($state->full) {
            $errno = CURLE_FILESIZE_EXCEEDED;
            $message = 'response too large';
        }
        if ($errno !== 0) {
            Logger::warning('cURL error: ' . $message, ['url' => $job['url']]);
            $status = 0;
            $state->body = '';
        }

        return self::createResult($status, $state->headers, $state->body, $job['url'], $total, $version, [
            'ttfb' => round($ttfb * 1000, 2),
            'error' => $errno,
            'errorMessage' => $message,
            'truncated' => $truncated,
        ]);
    }

    /** Respuesta de la red simulada, con los mismos topes que la real. */
    private static function fakeResponse(array $job): array {
        $r = (self::$transport)($job['method'], $job['url']) ?? ['statusCode' => 404];
        $body = $job['method'] === 'HEAD' ? '' : (string) ($r['body'] ?? '');
        $host = strtolower((string) parse_url($job['url'], PHP_URL_HOST));
        if (in_array($r['error'] ?? 0, [51, 60], true) && isset(self::$insecureHosts[$host])) {
            unset($r['error'], $r['errorMessage']);
        } elseif (!empty($r['error'])) {
            $r['statusCode'] = 0;
            $body = '';
        }
        $truncated = $job['maxBytes'] !== null && strlen($body) > $job['maxBytes'];
        if ($truncated) $body = substr($body, 0, $job['maxBytes']);
        return self::createResult(
            (int) ($r['statusCode'] ?? 200),
            array_change_key_case($r['headers'] ?? []),
            $body,
            $job['url'],
            (float) ($r['responseTime'] ?? 100),
            (string) ($r['httpVersion'] ?? '2'),
            ['truncated' => $truncated] + $r
        );
    }

    private static function sizeLimit(string $host): int {
        return str_ends_with(strtolower($host), '.googleapis.com') ? self::MAX_API_RESPONSE_SIZE : self::MAX_RESPONSE_SIZE;
    }

    /** Acumula un header. Los repetidos se unen (Set-Cookie, con salto de línea). */
    private static function collectHeader(array &$headers, string $line): void {
        if (str_starts_with($line, 'HTTP/')) {
            $headers = []; // empieza otra respuesta (p. ej. tras un 103)
            return;
        }
        $parts = explode(':', $line, 2);
        if (count($parts) !== 2) return;
        $name = strtolower(trim($parts[0]));
        $value = trim($parts[1]);
        if (!isset($headers[$name]) || $name === 'location') {
            $headers[$name] = $value;
        } else {
            $headers[$name] .= ($name === 'set-cookie' ? "\n" : ', ') . $value;
        }
    }

    /** Motor compartido: conserva las conexiones abiertas entre lotes. */
    private static function multi(): CurlMultiHandle {
        return self::$multi ??= curl_multi_init();
    }

    private static function closeMulti(): void {
        if (self::$multi !== null) curl_multi_close(self::$multi);
        self::$multi = null;
    }

    // ─── Anti-SSRF ─────────────────────────────────────────────────

    /**
     * Valida una URL contra SSRF. Retorna null si debe bloquearse.
     * Si es válida, retorna ['host', 'port', 'resolvedIp', 'dnsResolve'].
     * dnsResolve es la cadena para CURLOPT_RESOLVE (previene DNS rebinding).
     */
    private static function validateUrlForRequest(string $url): ?array {
        $parsed = parse_url($url);
        if ($parsed === false || empty($parsed['host']) || empty($parsed['scheme'])) {
            return null;
        }

        $scheme = strtolower($parsed['scheme']);
        if ($scheme !== 'http' && $scheme !== 'https') {
            Logger::warning("SSRF bloqueado: esquema no permitido $scheme");
            return null;
        }

        $host = $parsed['host'];
        $port = $parsed['port'] ?? ($scheme === 'https' ? 443 : 80);
        $resolvedIp = self::hostIp($host);
        if ($resolvedIp === null) return null;

        return [
            'host' => $host,
            'port' => $port,
            'resolvedIp' => $resolvedIp === $host ? null : $resolvedIp,
            'dnsResolve' => $resolvedIp === $host ? null : "$host:$port:$resolvedIp",
        ];
    }

    /** IP pública del host (él mismo si ya es una IP), o null si no se permite. */
    public static function hostIp(string $host): ?string {
        $key = strtolower($host);
        if (isset(self::$dnsCache[$key])) return self::$dnsCache[$key];

        $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;
        if (!$isIp && self::$transport !== null) {
            return $key === 'localhost' ? null : '203.0.113.10'; // sin DNS en las pruebas
        }
        $ip = $isIp ? $host : gethostbyname($host);
        if (!$isIp && $ip === $host) {
            Logger::warning("SSRF bloqueado: no se pudo resolver $host");
            return null;
        }
        if (!self::isPublicIp($ip)) {
            Logger::warning("SSRF bloqueado: $host apunta a la IP no pública $ip");
            return null;
        }
        if (self::$scanActive) self::$dnsCache[$key] = $ip;
        return $ip;
    }

    private static function isPublicIp(string $ip): bool {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        // 100.64.0.0/10 (red interna de proveedores) no lo cubre el filtro de PHP.
        $long = ip2long($ip);
        return $long === false || ($long & 0xFFC00000) !== ip2long('100.64.0.0');
    }

    /**
     * Resuelve una URL de redirect relativa o absoluta.
     * Retorna null si es malformada o usa esquema no permitido.
     */
    private static function resolveRedirectUrl(string $currentUrl, string $location): ?string {
        $location = trim($location);
        if ($location === '') {
            return null;
        }

        // URL absoluta
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }

        // Cualquier otro esquema absoluto (javascript:, data:, file:, ftp://...) → bloqueado
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location) && !preg_match('#^//#', $location)) {
            Logger::warning("SSRF bloqueado: redirect a esquema no permitido: $location");
            return null;
        }

        $base = parse_url($currentUrl);
        if ($base === false || empty($base['host']) || empty($base['scheme'])) {
            return null;
        }

        // Protocol-relative: //host/path
        if (str_starts_with($location, '//')) {
            return $base['scheme'] . ':' . $location;
        }

        $authority = $base['scheme'] . '://' . $base['host'];
        if (!empty($base['port'])) {
            $authority .= ':' . $base['port'];
        }

        // Absolute path: /path
        if (str_starts_with($location, '/')) {
            return $authority . $location;
        }

        // Relative path: path or ../path
        $basePath = $base['path'] ?? '/';
        $dir = substr($basePath, 0, strrpos($basePath, '/') + 1) ?: '/';
        return $authority . $dir . $location;
    }

    // ─── Certificado y versiones TLS ───────────────────────────────

    /**
     * Obtiene los datos del certificado que presenta un dominio.
     *
     * Solo lee el certificado (fechas, emisor, nombres). Si la cadena es de
     * confianza lo decide la petición HTTPS normal, que usa las autoridades
     * del servidor: aquí no se verifica para poder explicar qué está mal.
     *
     * @return array found, issuer, validFrom, validTo, daysUntilExpiry,
     *   expired, notYetValid, hostMatches, selfSigned, protocol
     */
    public static function getSslInfo(string $host): array {
        $result = [
            'found' => false, 'issuer' => '', 'validFrom' => '', 'validTo' => '',
            'daysUntilExpiry' => 0, 'expired' => false, 'notYetValid' => false,
            'hostMatches' => true, 'selfSigned' => false, 'protocol' => '',
        ];
        if (self::$transport !== null) {
            return ((self::$transport)('SSL', "ssl://$host:443") ?? []) + $result;
        }

        try {
            $socket = @self::openTls($host, ['capture_peer_cert' => true]);
            if ($socket === null) return $result;

            $params = stream_context_get_params($socket);
            $meta = stream_get_meta_data($socket);
            fclose($socket);

            $cert = openssl_x509_parse($params['options']['ssl']['peer_certificate'] ?? '');
            if ($cert === false) return $result;

            $from = (int) ($cert['validFrom_time_t'] ?? 0);
            $to = (int) ($cert['validTo_time_t'] ?? 0);
            $issuer = $cert['issuer'] ?? [];
            $issuerName = $issuer['O'] ?? $issuer['CN'] ?? '';

            return [
                'found' => true,
                'issuer' => is_array($issuerName) ? implode(', ', $issuerName) : (string) $issuerName,
                'validFrom' => date('Y-m-d', $from),
                'validTo' => date('Y-m-d', $to),
                'daysUntilExpiry' => max(0, (int) floor(($to - time()) / 86400)),
                'expired' => $to > 0 && $to < time(),
                'notYetValid' => $from > time(),
                'hostMatches' => self::certificateCovers($cert, $host),
                'selfSigned' => ($cert['issuer'] ?? null) === ($cert['subject'] ?? false),
                'protocol' => (string) ($meta['crypto']['protocol'] ?? ''),
            ];
        } catch (Throwable $e) {
            Logger::warning("Error obteniendo SSL info para $host: " . $e->getMessage());
        }

        return $result;
    }

    /**
     * ¿El servidor acepta una versión concreta de TLS?
     *
     * @param string $version '1.0' o '1.1'
     * @return bool|null null si no se puede saber (este servidor no puede
     *   hablar esa versión, o el sitio no respondió)
     */
    public static function acceptsTlsVersion(string $host, string $version): ?bool {
        if (self::$transport !== null) {
            return ((self::$transport)('TLS', "tls$version://$host:443") ?? [])['accepted'] ?? null;
        }
        $method = $version === '1.0' ? STREAM_CRYPTO_METHOD_TLSv1_0_CLIENT : STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT;
        // OpenSSL 3 trae TLS 1.0/1.1 apagado por defecto; SECLEVEL=0 lo permite.
        // Sin esto la prueba fallaba siempre en local y decía "todo bien".
        $warnings = '';
        set_error_handler(function (int $no, string $message) use (&$warnings): bool {
            $warnings .= $message . "\n";
            return true;
        });
        try {
            $socket = self::openTls($host, ['crypto_method' => $method, 'ciphers' => 'DEFAULT@SECLEVEL=0'], 4);
        } finally {
            restore_error_handler();
        }
        if ($socket !== null) {
            fclose($socket);
            return true;
        }
        if (preg_match('/no protocols available|no ciphers available|cipher match/i', $warnings)) {
            return null; // la limitación es de nuestro OpenSSL, no del sitio
        }
        // "Failed to enable crypto" = hubo conexión pero rechazó el protocolo.
        return stripos($warnings, 'enable crypto') !== false ? false : null;
    }

    /** Conexión TLS a la IP ya validada, sin comprobar la cadena. */
    private static function openTls(string $host, array $sslOptions, int $timeout = 5) {
        $ip = self::hostIp($host);
        if ($ip === null) return null;
        $context = stream_context_create(['ssl' => $sslOptions + [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'peer_name' => $host,
            'SNI_enabled' => true,
        ]]);
        $address = str_contains($ip, ':') ? "[$ip]" : $ip;
        $socket = stream_socket_client("ssl://$address:443", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
        return $socket === false ? null : $socket;
    }

    /** ¿El certificado incluye el host (SAN exacto o comodín de un nivel)? */
    private static function certificateCovers(array $cert, string $host): bool {
        $names = [];
        foreach (explode(',', (string) ($cert['extensions']['subjectAltName'] ?? '')) as $entry) {
            if (preg_match('/^\s*(?:DNS|IP Address):(.+)$/i', $entry, $m)) $names[] = strtolower(trim($m[1]));
        }
        if (!$names) {
            foreach ((array) ($cert['subject']['CN'] ?? []) as $cn) $names[] = strtolower($cn);
        }
        $host = strtolower($host);
        foreach ($names as $name) {
            if ($name === $host) return true;
            if (str_starts_with($name, '*.') && substr($name, 1) === strstr($host, '.')) return true;
        }
        return false;
    }
}
