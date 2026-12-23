<?php
declare(strict_types=1);

require_once __DIR__ . '/../Support/ScanTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Dominio registrable, DNS y versión vigente de WordPress. */
final class DomainAndDnsTest extends ScanTestCase
{
    public static function hosts(): array
    {
        return [
            ['www.tienda.com.co', 'tienda.com.co', false],
            ['www.fundacion.org.co', 'fundacion.org.co', false],
            ['www.uni.edu.co', 'uni.edu.co', false],
            ['banco.com.pa', 'banco.com.pa', false],
            ['blog.sitio.com.gt', 'sitio.com.gt', false],
            ['imaginawp.com', 'imaginawp.com', false],
            ['shop.example.co.uk', 'example.co.uk', false],
            ['cliente.wixsite.com', 'cliente.wixsite.com', true],
            ['1.2.3.4', null, false],
            ['com.co', null, false],
        ];
    }

    #[Test]
    #[DataProvider('hosts')]
    public function registrable_domain_follows_the_public_suffix_list(string $host, ?string $domain, bool $hosted): void
    {
        $this->assertSame($domain, DomainName::registrable($host));
        $this->assertSame($hosted, DomainName::isHostedSubdomain($host));
    }

    #[Test]
    public function dns_failure_is_not_the_same_as_no_records(): void
    {
        $this->serveDns('sinregistro.com', 'TXT', []);
        $this->serveDns('caido.com', 'TXT', null);
        $this->serveDns('largo.com', 'TXT', ['"v=spf1 include:a" " -all"']);
        $this->assertSame([], DnsLookup::records('sinregistro.com', 'TXT'));
        $this->assertNull(DnsLookup::records('caido.com', 'TXT'));
        $this->assertSame(['v=spf1 include:a -all'], DnsLookup::records('largo.com', 'TXT'));
    }

    #[Test]
    public function a_second_dns_service_answers_when_the_first_fails(): void
    {
        $this->serve('https://dns.google/resolve?name=sitio.com&type=MX', '<html>Error 502</html>', 502);
        $this->serveJson('https://cloudflare-dns.com/dns-query?name=sitio.com&type=MX', ['Status' => 0, 'Answer' => [['type' => 15, 'data' => '10 mx.sitio.com.']]]);
        $this->assertSame(['10 mx.sitio.com.'], DnsLookup::records('sitio.com', 'MX'));
    }

    #[Test]
    public function dnssec_reads_the_ds_record(): void
    {
        $this->serveDns('firmado.com', 'DS', ['2371 13 2 ABCD']);
        $this->serveDns('sinfirma.com', 'DS', []);
        $this->serveDns('caido.com', 'DS', null);
        $this->assertTrue(DnsLookup::hasDnssec('firmado.com'));
        $this->assertFalse(DnsLookup::hasDnssec('sinfirma.com'));
        $this->assertNull(DnsLookup::hasDnssec('caido.com'));
    }

    #[Test]
    public function latest_wordpress_comes_from_wordpress_org(): void
    {
        $offers = array_map(fn($v) => ['version' => $v], ['7.2', '7.2', '7.1.3', '6.7.12', 'nightly']);
        $this->serveJson('https://api.wordpress.org/core/version-check/1.7/', ['offers' => $offers]);
        $this->assertSame('7.2', WpCoreVersion::latest());
        $this->assertSame('6.7.12', WpCoreVersion::latestInBranch('6.7.2'));
        $this->assertNull(WpCoreVersion::latestInBranch('3.1'));
    }

    #[Test]
    public function latest_wordpress_is_unknown_when_the_service_fails(): void
    {
        $this->serve('https://api.wordpress.org/core/version-check/1.7/', '', 500);
        $this->assertNull(WpCoreVersion::latest());
    }
}
