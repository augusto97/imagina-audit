<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\Test;

/** Motor de Fetcher durante un scan, con la red simulada. */
final class FetcherScanTest extends ScanTestCase
{
    #[Test]
    public function each_url_is_downloaded_once_per_scan(): void
    {
        $this->serve('https://sitio.com/robots.txt', 'User-agent: *');
        Fetcher::multiGet(['a' => 'https://sitio.com/robots.txt', 'b' => 'https://sitio.com/robots.txt']);
        $this->assertSame('User-agent: *', Fetcher::get('https://sitio.com/robots.txt', 5, false)['body']);
        $this->assertCount(1, $this->requests);

        Fetcher::clearScanCache(); // el siguiente scan empieza limpio
        Fetcher::get('https://sitio.com/robots.txt', 5, false);
        $this->assertCount(2, $this->requests);
    }

    #[Test]
    public function max_bytes_returns_the_beginning_of_a_huge_file(): void
    {
        // Antes un backup.zip de más de 5 MB llegaba vacío y pasaba inadvertido.
        $this->serve('https://sitio.com/backup.zip', 'PK' . str_repeat('x', 100000));
        $r = Fetcher::get('https://sitio.com/backup.zip', 5, false, 0, 4096);
        $this->assertSame(200, $r['statusCode']);
        $this->assertTrue($r['truncated']);
        $this->assertSame(4096, strlen($r['body']));
        // Quien necesite el archivo entero no recibe el trozo cortado.
        $this->assertSame(100002, strlen(Fetcher::get('https://sitio.com/backup.zip', 5, false)['body']));
    }

    #[Test]
    public function redirects_are_followed_and_revalidated(): void
    {
        $this->serve('http://sitio.com/', '', 301, ['Location' => 'https://sitio.com/']);
        $this->serve('https://sitio.com/', 'hola');
        $r = Fetcher::get('http://sitio.com/');
        $this->assertSame('https://sitio.com/', $r['finalUrl']);
        $this->assertSame([['url' => 'http://sitio.com/', 'status' => 301]], $r['redirects']);

        $this->serve('https://malo.com/', '', 302, ['Location' => 'http://127.0.0.1/admin']);
        $this->assertSame(0, Fetcher::get('https://malo.com/')['statusCode']);
        $this->assertNotContains('GET http://127.0.0.1/admin', $this->requests);
    }

    #[Test]
    public function invalid_certificate_is_only_accepted_for_the_allowed_host(): void
    {
        $expired = ['error' => 60, 'errorMessage' => 'SSL certificate problem: certificate has expired', 'body' => 'hola'];
        $this->serve('https://vencido.com/', $expired);
        $this->serve('https://otro.com/', $expired);

        $this->assertTrue(Fetcher::isCertificateError(Fetcher::get('https://vencido.com/')));
        Fetcher::allowInvalidCertificate('vencido.com', $expired['errorMessage']);
        $this->assertSame('hola', Fetcher::get('https://vencido.com/')['body']);
        $this->assertSame(0, Fetcher::get('https://otro.com/')['statusCode']);

        Fetcher::endScan();
        $this->assertNull(Fetcher::certificateError('vencido.com'));
    }

    #[Test]
    public function carrier_grade_nat_addresses_are_blocked(): void
    {
        $this->assertSame(0, Fetcher::get('http://100.64.1.1/')['statusCode']);
        $this->assertSame([], $this->requests);
    }

    #[Test]
    public function repeated_headers_are_all_kept(): void
    {
        $collect = new ReflectionMethod(Fetcher::class, 'collectHeader');
        $headers = [];
        foreach (["HTTP/1.1 103 Early Hints\r\n", "Link: a\r\n", "HTTP/1.1 200 OK\r\n", "Set-Cookie: a=1\r\n", "Set-Cookie: b=2\r\n", "X-Robots-Tag: noindex\r\n", "X-Robots-Tag: nofollow\r\n"] as $line) {
            $collect->invokeArgs(null, [&$headers, $line]);
        }
        $this->assertSame(['set-cookie' => "a=1\nb=2", 'x-robots-tag' => 'noindex, nofollow'], $headers);
    }
}
