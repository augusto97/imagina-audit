<?php
/**
 * Consultas JSON a servicios externos (wordpress.org, WPVulnerability, RDAP,
 * DNS sobre HTTPS…) con cache en disco.
 *
 * Regla: un fallo del servicio NUNCA se guarda ni se confunde con una
 * respuesta vacía. Antes un error se guardaba 24 h y el informe decía
 * "sin vulnerabilidades"; ahora status 0 significa "no se pudo comprobar".
 */

class RemoteJson {
    /**
     * Consulta varias URLs en paralelo.
     *
     * @param array $specs clave → ['url' => string, 'cache' => string, 'ttl' => int]
     * @return array clave → ['status' => int, 'data' => ?array]. status es 200,
     *   404 (el servicio dice que no existe) o 0 (no se pudo consultar).
     */
    public static function many(array $specs, int $timeout = 6): array {
        // En las pruebas la red es simulada y el disco no debe intervenir.
        $cache = Fetcher::isFaked() ? null : new Cache();
        $results = [];
        $urls = [];

        foreach ($specs as $key => $spec) {
            $hit = $cache?->getByName($spec['cache']);
            if (is_array($hit) && isset($hit['status'])) {
                $results[$key] = $hit;
            } else {
                $urls[$key] = $spec['url'];
            }
        }

        foreach (Fetcher::multiGet($urls, $timeout, true) as $key => $response) {
            $status = $response['statusCode'];
            $data = json_decode($response['body'], true);
            $data = is_array($data) ? $data : null;

            if (($status === 200 && $data !== null) || $status === 404) {
                $results[$key] = ['status' => $status, 'data' => $data];
                $cache?->setByName($specs[$key]['cache'], $results[$key], $specs[$key]['ttl']);
            } else {
                $results[$key] = ['status' => 0, 'data' => null];
            }
        }

        return $results;
    }

    /** Direcciones de estas consultas que no están en el cache de disco. */
    public static function pending(array $specs): array {
        $cache = Fetcher::isFaked() ? null : new Cache();
        return array_column(array_filter($specs, fn($spec) => !isset($cache?->getByName($spec['cache'])['status'])), 'url');
    }

    /** Igual que many() para una sola consulta. */
    public static function one(array $spec, int $timeout = 6): array {
        return self::many(['r' => $spec], $timeout)['r'];
    }
}
