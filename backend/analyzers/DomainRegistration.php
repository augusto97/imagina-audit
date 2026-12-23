<?php
/**
 * Datos del registro del dominio (registrador, fechas y estado) por RDAP, el
 * reemplazo oficial de WHOIS.
 */

class DomainRegistration {
    /** Consulta que se precarga, o null si el dominio no es del cliente (algo.vercel.app). */
    public static function spec(string $host): ?array {
        $domain = DomainName::isHostedSubdomain($host) ? null : DomainName::registrable($host);
        return $domain === null ? null : [
            'url' => 'https://rdap.org/domain/' . rawurlencode($domain),
            'cache' => "rdap_$domain",
            'ttl' => 43200,
        ];
    }

    /**
     * @return array|null null si no se pudo consultar (muchas extensiones de
     *   país no publican RDAP) — nunca significa "dominio sin problemas".
     */
    public static function lookup(string $host): ?array {
        $spec = self::spec($host);
        if ($spec === null) return null;
        $response = RemoteJson::one($spec);
        if ($response['status'] !== 200) return null;
        $data = $response['data'];

        $info = [
            'domain' => DomainName::registrable($host),
            'registrar' => null, 'createdDate' => null, 'expiryDate' => null, 'daysUntilExpiry' => null,
            'status' => array_map('strtolower', array_filter((array) ($data['status'] ?? []), 'is_string')),
        ];
        foreach ((array) ($data['entities'] ?? []) as $entity) {
            if (!in_array('registrar', (array) ($entity['roles'] ?? []), true)) continue;
            foreach ((array) ($entity['vcardArray'][1] ?? []) as $field) {
                if (($field[0] ?? '') === 'fn' && is_string($field[3] ?? null)) $info['registrar'] = $field[3];
            }
            $info['registrar'] ??= $entity['handle'] ?? null;
            break;
        }
        foreach ((array) ($data['events'] ?? []) as $event) {
            $time = strtotime((string) ($event['eventDate'] ?? ''));
            if ($time === false) continue;
            if (($event['eventAction'] ?? '') === 'registration') $info['createdDate'] = gmdate('Y-m-d', $time);
            if (($event['eventAction'] ?? '') === 'expiration') {
                $info['expiryDate'] = gmdate('Y-m-d', $time);
                $info['daysUntilExpiry'] = (int) floor(($time - time()) / 86400);
            }
        }
        return $info;
    }
}
