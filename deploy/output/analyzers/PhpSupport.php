<?php
/**
 * Calendario oficial de soporte de PHP (php.net/supported-versions).
 */

class PhpSupport {
    /** Rama → último día con correcciones de seguridad. */
    private const END_OF_LIFE = [
        '5.2' => '2011-01-06', '5.3' => '2014-08-14', '5.4' => '2015-09-03', '5.5' => '2016-07-21', '5.6' => '2018-12-31',
        '7.0' => '2019-01-10', '7.1' => '2019-12-01', '7.2' => '2020-11-30', '7.3' => '2021-12-06', '7.4' => '2022-11-28',
        '8.0' => '2023-11-26', '8.1' => '2025-12-31', '8.2' => '2026-12-31',
        '8.3' => '2027-12-31', '8.4' => '2028-12-31', '8.5' => '2029-12-31',
    ];

    /**
     * @return array{branch: string, state: string, date: ?string} state:
     *   'supported', 'ended' o 'unknown' (rama más nueva que este calendario)
     */
    public static function status(string $version, ?int $now = null): array {
        $branch = implode('.', array_slice(explode('.', $version), 0, 2));
        $date = self::END_OF_LIFE[$branch] ?? null;
        if ($date === null) {
            $state = version_compare($branch, '7.0', '<') ? 'ended' : 'unknown';
            return ['branch' => $branch, 'state' => $state, 'date' => null];
        }
        return ['branch' => $branch, 'state' => strtotime("$date 23:59:59 UTC") < ($now ?? time()) ? 'ended' : 'supported', 'date' => $date];
    }
}
