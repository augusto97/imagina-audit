<?php
/**
 * IP real del visitante.
 *
 * Detrás de Cloudflare o de un nginx local, REMOTE_ADDR es la del intermediario:
 * todos los visitantes parecían uno solo y compartían los límites por IP. Las
 * cabeceras que la traen las puede escribir cualquiera, así que solo se creen
 * cuando la conexión llega de verdad de ese intermediario.
 */
final class ClientIp {

    /** https://www.cloudflare.com/ips/ */
    private const CLOUDFLARE = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public static function get(?array $server = null): string {
        $server ??= $_SERVER;
        $ip = (string) ($server['REMOTE_ADDR'] ?? 'unknown');

        // nginx o el proxy del hosting en la misma máquina: añade la IP que ve
        // al final de la lista, así que la última es la única que no se inventa.
        if (self::in($ip, ['127.0.0.0/8', '::1/128'])) {
            $chain = explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? $server['HTTP_X_REAL_IP'] ?? ''));
            $ip = self::valid(end($chain)) ?? $ip;
        }
        if (self::in($ip, self::CLOUDFLARE)) {
            $ip = self::valid($server['HTTP_CF_CONNECTING_IP'] ?? '') ?? $ip;
        }
        return $ip;
    }

    /** ¿Hay un intermediario que no se reconoce? Entonces los límites se comparten. */
    public static function behindUnknownProxy(?array $server = null): bool {
        $server ??= $_SERVER;
        $forwarded = self::valid(explode(',', (string) ($server['HTTP_X_FORWARDED_FOR'] ?? ''))[0]);
        return $forwarded !== null && $forwarded !== self::get($server);
    }

    private static function valid(mixed $ip): ?string {
        $ip = trim((string) $ip);
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }

    private static function in(string $ip, array $ranges): bool {
        $bin = @inet_pton($ip);
        if ($bin === false) return false;
        foreach ($ranges as $range) {
            [$net, $bits] = explode('/', $range);
            $net = inet_pton($net);
            if (strlen($net) !== strlen($bin)) continue;
            $bytes = intdiv((int) $bits, 8);
            $mask = chr(0xFF << (8 - (int) $bits % 8) & 0xFF);
            if (strncmp($net, $bin, $bytes) === 0
                && ((int) $bits % 8 === 0 || ($net[$bytes] & $mask) === ($bin[$bytes] & $mask))) return true;
        }
        return false;
    }
}
