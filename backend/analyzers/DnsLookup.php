<?php
/**
 * Consultas DNS por HTTPS (TXT, MX, DS, NS).
 *
 * dns_get_record() de PHP no sirve para DNSSEC (no conoce DS/DNSKEY) y en
 * muchos hostings devuelve una lista vacía cuando la consulta falla, así que
 * el informe decía "no configurado" sin haberlo comprobado. Aquí null es
 * "no se pudo consultar" y [] es "consultado: no existe".
 */

class DnsLookup {
    private const TYPES = ['A' => 1, 'NS' => 2, 'MX' => 15, 'TXT' => 16, 'DS' => 43];

    /** Consulta para precargar junto al resto de servicios. */
    public static function spec(string $name, string $type): array {
        return [
            'url' => 'https://dns.google/resolve?name=' . rawurlencode($name) . '&type=' . $type,
            'cache' => "dns_{$type}_{$name}",
            'ttl' => 3600,
        ];
    }

    /**
     * Valores de los registros de un nombre.
     * @return string[]|null null si no se pudo consultar
     */
    public static function records(string $name, string $type): ?array {
        $records = self::parse(RemoteJson::one(self::spec($name, $type), 5)['data'], $type);
        if ($records !== null) return $records;

        $backup = self::spec($name, $type);
        $backup['url'] = 'https://cloudflare-dns.com/dns-query?ct=application/dns-json&name=' . rawurlencode($name) . "&type=$type";
        return self::parse(RemoteJson::one($backup, 5)['data'], $type);
    }

    /** ¿El dominio está firmado con DNSSEC? null si no se pudo consultar. */
    public static function hasDnssec(string $domain): ?bool {
        $records = self::records($domain, 'DS');
        return $records === null ? null : $records !== [];
    }

    private static function parse(?array $data, string $type): ?array {
        // 0 = respuesta normal, 3 = el nombre no existe. El resto son fallos.
        if ($data === null || !in_array($data['Status'] ?? -1, [0, 3], true)) return null;
        $values = [];
        foreach ($data['Answer'] ?? [] as $answer) {
            if (($answer['type'] ?? 0) !== self::TYPES[$type]) continue;
            $value = (string) ($answer['data'] ?? '');
            // Un TXT largo llega partido: "v=spf1 …" "… -all"
            if ($type === 'TXT') $value = str_replace(['" "', '"'], '', $value);
            $values[] = $value;
        }
        return $values;
    }
}
