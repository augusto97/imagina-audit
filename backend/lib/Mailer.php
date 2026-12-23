<?php
/**
 * Envío de emails por SMTP
 * Compatible con hosting compartido (sin librerías externas)
 * Usa fsockopen para conectar directamente al servidor SMTP
 */

class Mailer {
    /**
     * Envía un email usando SMTP configurado en settings
     * Fallback a mail() si SMTP no está configurado
     */
    public static function send(string $to, string $subject, string $body): bool {
        // Obtener configuración SMTP de la DB
        $smtp = self::getSmtpConfig();

        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Logger::warning('Email no enviado: destinatario no válido');
            return false;
        }

        // Si no hay SMTP configurado, intentar con mail()
        if (empty($smtp['host'])) {
            $headers = "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
            if (filter_var($smtp['from_email'], FILTER_VALIDATE_EMAIL)) {
                $headers .= 'From: ' . self::address($smtp['from_name'], $smtp['from_email']) . "\r\n";
            }
            return @mail($to, self::header($subject), self::crlf($body), $headers);
        }

        // Enviar por SMTP
        try {
            return self::sendSmtp($smtp, $to, $subject, $body);
        } catch (Throwable $e) {
            Logger::error('Error enviando email SMTP: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtiene la configuración SMTP desde la tabla settings
     */
    private static function getSmtpConfig(): array {
        $config = [
            'host' => '',
            'port' => 587,
            'username' => '',
            'password' => '',
            'encryption' => 'tls', // tls, ssl, o vacío
            'from_email' => '',
            'from_name' => 'Imagina Audit',
        ];

        try {
            $db = Database::getInstance();
            $keys = ['smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_encryption', 'smtp_from_email', 'smtp_from_name'];
            $placeholders = implode(',', array_fill(0, count($keys), '?'));
            $rows = $db->query("SELECT `key`, value FROM settings WHERE `key` IN ($placeholders)", $keys);

            foreach ($rows as $row) {
                $field = str_replace('smtp_', '', $row['key']);
                $config[$field] = $row['value'];
            }

            $config['port'] = (int) $config['port'] ?: 587;
        } catch (Throwable $e) {
            Logger::warning('Error leyendo config SMTP: ' . $e->getMessage());
        }

        return $config;
    }

    /**
     * Envía un email directamente por SMTP usando sockets
     */
    private static function sendSmtp(array $smtp, string $to, string $subject, string $body): bool {
        $host = $smtp['host'];
        $port = $smtp['port'];
        $username = $smtp['username'];
        $password = $smtp['password'];
        $encryption = $smtp['encryption'];
        $fromEmail = $smtp['from_email'] ?: $username;
        $fromName = $smtp['from_name'] ?: 'Imagina Audit';

        // Conectar al servidor SMTP
        $prefix = ($encryption === 'ssl') ? 'ssl://' : '';
        $socket = @fsockopen($prefix . $host, $port, $errno, $errstr, 10);

        if (!$socket) {
            Logger::error("SMTP conexión fallida: $errstr ($errno)");
            return false;
        }

        // Leer saludo del servidor
        self::smtpRead($socket);

        // EHLO
        self::smtpWrite($socket, "EHLO " . gethostname());
        self::smtpRead($socket);

        // STARTTLS si es TLS
        if ($encryption === 'tls') {
            self::smtpWrite($socket, "STARTTLS");
            $response = self::smtpRead($socket);
            if (strpos($response, '220') !== 0) {
                fclose($socket);
                Logger::error('SMTP STARTTLS falló');
                return false;
            }

            // Habilitar TLS en el socket
            $crypto = stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if (!$crypto) {
                fclose($socket);
                Logger::error('SMTP TLS crypto falló');
                return false;
            }

            // Re-enviar EHLO después de TLS
            self::smtpWrite($socket, "EHLO " . gethostname());
            self::smtpRead($socket);
        }

        // AUTH LOGIN
        if (!empty($username)) {
            self::smtpWrite($socket, "AUTH LOGIN");
            self::smtpRead($socket);

            self::smtpWrite($socket, base64_encode($username));
            self::smtpRead($socket);

            self::smtpWrite($socket, base64_encode($password));
            $authResponse = self::smtpRead($socket);

            if (strpos($authResponse, '235') === false) {
                fclose($socket);
                Logger::error('SMTP autenticación fallida: ' . trim($authResponse));
                return false;
            }
        }

        $fromEmail = self::oneLine($fromEmail);

        // MAIL FROM
        self::smtpWrite($socket, "MAIL FROM:<$fromEmail>");
        $mailFromResp = self::smtpRead($socket);
        if (strpos($mailFromResp, '250') === false) {
            fclose($socket);
            Logger::error('SMTP MAIL FROM rechazado: ' . trim($mailFromResp));
            return false;
        }

        // RCPT TO
        self::smtpWrite($socket, "RCPT TO:<$to>");
        $rcptResp = self::smtpRead($socket);
        if (strpos($rcptResp, '250') === false) {
            fclose($socket);
            Logger::error('SMTP RCPT TO rechazado: ' . trim($rcptResp));
            return false;
        }

        // DATA
        self::smtpWrite($socket, "DATA");
        $dataResp = self::smtpRead($socket);
        if (strpos($dataResp, '354') === false) {
            fclose($socket);
            Logger::error('SMTP DATA rechazado: ' . trim($dataResp));
            return false;
        }

        $message = 'From: ' . self::address($fromName, $fromEmail) . "\r\n"
            . "To: <$to>\r\n"
            . 'Subject: ' . self::header($subject) . "\r\n"
            . 'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . (substr((string) strrchr($fromEmail, '@'), 1) ?: 'localhost') . ">\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n"
            . 'Date: ' . date('r') . "\r\n"
            . "\r\n"
            . self::dataBody($body) . "\r\n"
            . '.';

        self::smtpWrite($socket, $message);
        $sendResponse = self::smtpRead($socket);

        // QUIT
        self::smtpWrite($socket, "QUIT");
        fclose($socket);

        $success = strpos($sendResponse, '250') !== false;
        if (!$success) {
            Logger::error('SMTP envío falló: ' . trim($sendResponse));
        }

        return $success;
    }

    /**
     * Envía un email de prueba para verificar la configuración
     */
    public static function sendTest(string $to): bool {
        return self::send(
            $to,
            Translator::t('email.test.subject'),
            Translator::t('email.test.body', ['date' => date('d/m/Y H:i:s')])
        );
    }

    /**
     * Cuerpo listo para el comando DATA.
     *
     * El mensaje termina en una línea con un solo punto. Los saltos sueltos (\n
     * o \r) se convierten primero a CRLF: hay servidores que los aceptan como
     * fin de línea, y así un nombre como "x\n.\nMAIL FROM:…" cerraba el correo
     * y enviaba otro. Después se duplica el punto inicial de cada línea.
     */
    public static function dataBody(string $body): string {
        return (string) preg_replace('/^\./m', '..', self::crlf($body));
    }

    private static function crlf(string $text): string {
        return (string) preg_replace('/\r\n|\r|\n/', "\r\n", str_replace("\0", '', $text));
    }

    private static function oneLine(string $text): string {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text));
    }

    /** Valor de cabecera en una línea; con acentos, codificado (RFC 2047). */
    public static function header(string $value): string {
        $value = mb_scrub(self::oneLine($value), 'UTF-8');
        if (!preg_match('/[^\x20-\x7E]/', $value)) return $value;
        // Cada palabra codificada admite 75 caracteres: 45 bytes de texto.
        $words = [];
        for ($rest = $value; $rest !== ''; $rest = substr($rest, strlen($chunk))) {
            $chunk = mb_strcut($rest, 0, 45, 'UTF-8');
            $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
        }
        return implode("\r\n ", $words);
    }

    private static function address(string $name, string $email): string {
        $name = self::oneLine($name);
        $name = preg_match('/[^\x20-\x7E]/', $name) ? self::header($name) : '"' . addcslashes($name, '"\\') . '"';
        return "$name <" . self::oneLine($email) . '>';
    }

    private static function smtpWrite($socket, string $data): void {
        fwrite($socket, $data . "\r\n");
    }

    private static function smtpRead($socket): string {
        $response = '';
        while ($line = fgets($socket, 515)) {
            $response .= $line;
            // Si el 4to carácter es espacio, es la última línea
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $response;
    }
}
