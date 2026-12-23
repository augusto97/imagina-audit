<?php
/**
 * Lee un robots.txt con las mismas reglas que Google (RFC 9309): el grupo de
 * "googlebot" reemplaza al de "*", y entre Allow y Disallow gana la ruta más larga.
 */

class RobotsTxt {
    /** @var array[] grupos: ['agents' => string[], 'rules' => [bool permitido, string ruta][]] */
    private array $groups = [];
    /** @var string[] */
    public array $sitemaps = [];
    public int $lines = 0;
    public int $disallows = 0;

    public function __construct(string $body) {
        $group = ['agents' => [], 'rules' => []];
        foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line) ?? '', " \t\xEF\xBB\xBF");
            if (!preg_match('/^([a-z\-]+)\s*:\s*(.*)$/i', $line, $m)) continue;
            $this->lines++;
            [$field, $value] = [strtolower($m[1]), trim($m[2])];
            if ($field === 'user-agent') {
                // Varios user-agent seguidos comparten las reglas que vienen después.
                if ($group['rules']) {
                    $this->groups[] = $group;
                    $group = ['agents' => [], 'rules' => []];
                }
                $group['agents'][] = strtolower($value);
            } elseif ($field === 'allow' || $field === 'disallow') {
                if ($field === 'disallow' && $value !== '') $this->disallows++;
                if ($group['agents']) $group['rules'][] = [$field === 'allow', $value];
            } elseif ($field === 'sitemap' && $value !== '') {
                $this->sitemaps[] = $value;
            }
        }
        $this->groups[] = $group;
    }

    /** Un sitio que responde 200 a todo entrega su portada en /robots.txt: eso no es un robots.txt. */
    public static function isValid(array $response): bool {
        return $response['statusCode'] === 200
            && !preg_match('/^\s*(?:<!doctype|<html|<\?xml|<head|\{)/i', $response['body'])
            && !str_contains(strtolower($response['headers']['content-type'] ?? ''), 'text/html');
    }

    /** ¿Puede Google visitar esta ruta? */
    public function allowsGoogle(string $path): bool {
        $rules = $this->rulesFor('googlebot') ?? $this->rulesFor('*') ?? [];
        $best = ['length' => -1, 'allow' => true];
        foreach ($rules as [$allow, $rule]) {
            if ($rule === '' || !self::matches($rule, $path)) continue;
            $length = strlen($rule);
            if ($length > $best['length'] || $length === $best['length'] && $allow) $best = ['length' => $length, 'allow' => $allow];
        }
        return $best['allow'];
    }

    private function rulesFor(string $agent): ?array {
        $rules = null;
        foreach ($this->groups as $group) {
            if (in_array($agent, $group['agents'], true)) $rules = array_merge($rules ?? [], $group['rules']);
        }
        return $rules;
    }

    private static function matches(string $rule, string $path): bool {
        $end = str_ends_with($rule, '$');
        $pattern = str_replace('\*', '.*', preg_quote($end ? substr($rule, 0, -1) : $rule, '~'));
        return (bool) preg_match('~^' . $pattern . ($end ? '$' : '') . '~', $path);
    }
}
