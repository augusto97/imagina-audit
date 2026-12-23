<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Base para probar analyzers sin red.
 *
 * Las respuestas se declaran con $this->serve(). Lo no declarado responde
 * 404, igual que un servidor sano ante una ruta inexistente.
 */
abstract class ScanTestCase extends TestCase
{
    /** @var array<string, array|callable> "METHOD url" o url → respuesta */
    private array $responses = [];
    /** @var string[] Peticiones hechas, en orden */
    protected array $requests = [];

    protected function setUp(): void
    {
        Translator::setLang('es');
        Fetcher::setTransport(function (string $method, string $url): ?array {
            $this->requests[] = "$method $url";
            $response = $this->responses["$method $url"] ?? $this->responses[$url] ?? null;
            if ($response === null) {
                foreach ($this->responses as $pattern => $candidate) {
                    if ($pattern[0] === '~' && preg_match($pattern, $url)) {
                        $response = $candidate;
                        break;
                    }
                }
            }
            return is_callable($response) ? $response($url) : $response;
        });
    }

    protected function tearDown(): void
    {
        Fetcher::setTransport(null);
        Fetcher::endScan();
    }

    /**
     * Declara una respuesta. $url puede ser exacta, "HEAD https://…" o un
     * patrón entre virgulillas (~patrón~).
     */
    protected function serve(string $url, string|array|callable $response, int $status = 200, array $headers = []): void
    {
        // Si cambia a mitad de la prueba, vale la nueva.
        if ($url[0] === '~') Fetcher::clearScanCache();
        else Fetcher::forgetUrl($url);
        $this->responses[$url] = is_string($response)
            ? ['statusCode' => $status, 'body' => $response, 'headers' => $headers]
            : $response;
    }

    /** Declara una respuesta JSON. */
    protected function serveJson(string $url, array $data, int $status = 200): void
    {
        $this->serve($url, (string) json_encode($data), $status, ['content-type' => 'application/json']);
    }

    /** DNS simulado: valores del registro, o null si la consulta falla. */
    protected function serveDns(string $name, string $type, ?array $values): void
    {
        $code = ['A' => 1, 'NS' => 2, 'MX' => 15, 'TXT' => 16, 'DS' => 43][$type];
        $url = 'https://dns.google/resolve?name=' . rawurlencode($name) . '&type=' . $type;
        if ($values === null) {
            $this->serve($url, '', 503);
            $this->serve("~^https://cloudflare-dns\\.com/dns-query\\?.*name=" . preg_quote(rawurlencode($name), '~') . "&type=$type$~", '', 503);
            return;
        }
        $this->serveJson($url, [
            'Status' => 0,
            'Answer' => array_map(fn($v) => ['name' => "$name.", 'type' => $code, 'data' => $v], $values),
        ]);
    }

    /** Busca una métrica por id dentro de una lista o de un módulo. */
    protected function metric(array $source, string $id): array
    {
        $metric = $this->findMetric($source, $id);
        $this->assertNotNull($metric, "No se emitió la métrica $id");
        return $metric;
    }

    protected function findMetric(array $source, string $id): ?array
    {
        foreach ($source['metrics'] ?? $source as $metric) {
            if (($metric['id'] ?? '') === $id) return $metric;
        }
        return null;
    }

    protected function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../fixtures/' . $name);
    }
}
