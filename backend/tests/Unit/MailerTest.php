<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** El nombre de un prospecto acaba dentro de un correo: no puede cerrar el mensaje. */
final class MailerTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function smuggling(): array
    {
        return [
            'LF' => ["x\n.\nMAIL FROM:<a@b.c>"],
            'LF y CRLF' => ["x\n.\r\nMAIL FROM:<a@b.c>"],
            'CRLF y LF' => ["x\r\n.\nMAIL FROM:<a@b.c>"],
            'CR' => ["x\r.\rMAIL FROM:<a@b.c>"],
            'CR y CRLF' => ["x\r.\r\nMAIL FROM:<a@b.c>"],
            'al principio' => [".\r\nMAIL FROM:<a@b.c>"],
            'con NUL' => ["x\r\n\0.\r\nMAIL FROM:<a@b.c>"],
        ];
    }

    #[Test]
    #[DataProvider('smuggling')]
    public function body_never_ends_the_message_early(string $body): void
    {
        $data = Mailer::dataBody($body);
        $this->assertDoesNotMatchRegularExpression('/(?<!\r)\n|\r(?!\n)/', $data, 'solo hay saltos CRLF');
        foreach (explode("\r\n", $data) as $line) $this->assertNotSame('.', $line);
        $this->assertStringContainsString('MAIL FROM:<a@b.c>', $data, 'el texto se conserva');
    }

    #[Test]
    public function headers_stay_on_one_logical_line_and_encode_accents(): void
    {
        $this->assertSame('Nuevo lead Bcc: x@x.co', Mailer::header("Nuevo lead\r\nBcc: x@x.co"));
        $long = 'Informe de auditoría para una señal muy larga ' . str_repeat('ñ', 60);
        $header = Mailer::header($long);
        foreach (explode("\r\n ", $header) as $word) {
            $this->assertMatchesRegularExpression('/^=\?UTF-8\?B\?[A-Za-z0-9+\/=]+\?=$/', $word);
            $this->assertLessThanOrEqual(75, strlen($word));
        }
        $this->assertSame($long, mb_decode_mimeheader($header));
    }
}
