<?php
/**
 * SqlDumpReader — lee un volcado SQL sentencia a sentencia, en streaming.
 *
 * Entiende literales, identificadores entrecomillados y comentarios, así que
 * un `;`, un salto de línea, un `--` o un byte NUL DENTRO de un literal nunca
 * parten la sentencia (los informes se guardan comprimidos: son binarios).
 *
 * Acepta archivos planos o `.gz` y solo mantiene en memoria la sentencia
 * actual, no el archivo entero.
 *
 * Diferencias por motor:
 *   - sqlite: '' escapa una comilla; `\` es un carácter normal; `--` comenta.
 *   - mysql:  además `\x` escapa; `-- ` y `#` comentan; `/*! ... *\/` se conserva.
 */
final class SqlDumpReader
{
    private const CHUNK = 262144;

    /** @var resource|null */
    private $fh = null;
    private string $buf = '';
    private int $pos = 0;
    private bool $eof = false;

    /** Texto de los comentarios de línea completos (cabecera y cierre del volcado). */
    private array $headComments = [];
    private string $lastComment = '';

    public function __construct(private string $path, private bool $mysql)
    {
    }

    /** Primeros comentarios `--` del archivo (hasta 10). */
    public function headComments(): array
    {
        return $this->headComments;
    }

    /** Último comentario `--` leído: sirve para comprobar la marca de cierre. */
    public function lastComment(): string
    {
        return $this->lastComment;
    }

    /**
     * Itera las sentencias (sin el `;` final ni comentarios).
     *
     * @return Generator<int,string>
     * @throws RuntimeException si el archivo no se puede leer o está cortado.
     */
    public function statements(): Generator
    {
        $this->open();
        try {
            $stmt = '';
            // Caracteres que cambian el estado fuera de un literal.
            $stops = $this->mysql ? "'\"`;-/#" : "'\"`[;-/";
            while (true) {
                if ($stmt === '') {
                    $this->skipBlankAndNoise();
                }
                $n = strcspn($this->buf, $stops, $this->pos);
                if ($n > 0) {
                    $stmt .= substr($this->buf, $this->pos, $n);
                    $this->pos += $n;
                }
                if ($this->pos >= strlen($this->buf)) {
                    if (!$this->fill()) break;
                    continue;
                }

                $c = $this->buf[$this->pos];
                if ($c === ';') {
                    $this->pos++;
                    $out = trim($stmt);
                    $stmt = '';
                    if ($out !== '') yield $out;
                    continue;
                }
                if ($c === "'" || $c === '"' || $c === '`' || $c === '[') {
                    $this->pos++;
                    $stmt .= $c . $this->readQuoted($c === '[' ? ']' : $c);
                    continue;
                }

                // Quedan `-`, `/` y `#`: ¿comentario u operador?
                $this->ensure(3);
                $next = $this->buf[$this->pos + 1] ?? '';
                if ($c === '#') {
                    $this->readLine();
                    continue;
                }
                if ($c === '-' && $next === '-') {
                    $third = $this->buf[$this->pos + 2] ?? "\n";
                    if (!$this->mysql || ctype_space($third)) {
                        $this->noteComment($this->readLine());
                        $stmt .= "\n";
                        continue;
                    }
                }
                if ($c === '/' && $next === '*') {
                    $third = $this->buf[$this->pos + 2] ?? '';
                    $comment = $this->readBlockComment();
                    if ($this->mysql && $third === '!') $stmt .= $comment;
                    else $stmt .= ' ';
                    continue;
                }
                $stmt .= $c;
                $this->pos++;
            }
            if (trim($stmt) !== '') {
                throw new RuntimeException('El volcado SQL está incompleto: la última sentencia no termina.');
            }
        } finally {
            $this->close();
        }
    }

    /**
     * Separa los literales de un `VALUES (...)[, (...)]` de SQLite.
     *
     * @return array<int, array<int, string|int|float|null>> una lista de valores por fila
     */
    public static function parseSqliteValues(string $sql, int $offset): array
    {
        $len = strlen($sql);
        $i = $offset;
        $rows = [];
        while (true) {
            $i += strspn($sql, " \t\r\n", $i);
            if ($i >= $len) break;
            if ($rows !== []) {
                if ($sql[$i] !== ',') throw new RuntimeException('INSERT con formato inesperado.');
                $i++;
                $i += strspn($sql, " \t\r\n", $i);
            }
            if (($sql[$i] ?? '') !== '(') throw new RuntimeException('INSERT con formato inesperado.');
            $i++;
            $row = [];
            while (true) {
                $i += strspn($sql, " \t\r\n", $i);
                $c = $sql[$i] ?? '';
                if ($c === "'") {
                    $i++;
                    $value = '';
                    while (true) {
                        $q = strpos($sql, "'", $i);
                        if ($q === false) throw new RuntimeException('Literal sin cerrar en el volcado.');
                        $value .= substr($sql, $i, $q - $i);
                        $i = $q + 1;
                        if (($sql[$i] ?? '') !== "'") break;
                        $value .= "'";
                        $i++;
                    }
                    $row[] = $value;
                } elseif (preg_match('/\G(?:NULL|X\'([0-9A-F]*)\'|[+-]?[0-9.]+(?:E[+-]?[0-9]+)?)/i', $sql, $m, 0, $i)) {
                    if (strcasecmp($m[0], 'NULL') === 0) $row[] = null;
                    elseif (isset($m[1])) $row[] = (string) hex2bin($m[1]);
                    else $row[] = $m[0] + 0;
                    $i += strlen($m[0]);
                } else {
                    throw new RuntimeException('Valor no reconocido en el volcado.');
                }
                $i += strspn($sql, " \t\r\n", $i);
                $c = $sql[$i] ?? '';
                $i++;
                if ($c === ',') continue;
                if ($c === ')') break;
                throw new RuntimeException('INSERT con formato inesperado.');
            }
            $rows[] = $row;
        }
        if ($rows === []) throw new RuntimeException('INSERT sin valores.');
        return $rows;
    }

    // ─── Lectura ──────────────────────────────────────────────────────

    private function open(): void
    {
        $this->close();
        $this->buf = '';
        $this->pos = 0;
        $this->eof = false;
        $this->headComments = [];
        $this->lastComment = '';
        // gzopen lee también archivos sin comprimir.
        $fh = function_exists('gzopen') ? @gzopen($this->path, 'rb') : @fopen($this->path, 'rb');
        if (!$fh) throw new RuntimeException('No se pudo leer el archivo de respaldo.');
        $this->fh = $fh;
    }

    private function close(): void
    {
        if (is_resource($this->fh)) fclose($this->fh);
        $this->fh = null;
    }

    /** Descarta lo ya consumido y añade otro bloque. false = fin del archivo. */
    private function fill(): bool
    {
        if ($this->eof) return false;
        $chunk = fread($this->fh, self::CHUNK);
        if ($chunk === false || $chunk === '') {
            $this->eof = true;
            return false;
        }
        $this->buf = $this->pos > 0 ? substr($this->buf, $this->pos) . $chunk : $this->buf . $chunk;
        $this->pos = 0;
        return true;
    }

    /** Intenta tener al menos $n bytes por delante. */
    private function ensure(int $n): bool
    {
        while (strlen($this->buf) - $this->pos < $n) {
            if (!$this->fill()) return false;
        }
        return true;
    }

    private function skipBlankAndNoise(): void
    {
        while (true) {
            $this->pos += strspn($this->buf, " \t\r\n", $this->pos);
            if ($this->pos >= strlen($this->buf)) {
                if (!$this->fill()) return;
                continue;
            }
            // Avisos que `mysqldump … 2>&1` dejaba dentro de respaldos antiguos.
            if ($this->mysql && ($this->buf[$this->pos] ?? '') === 'm') {
                $this->ensure(14);
                if (preg_match('/\G(?:mysqldump|mariadb-dump):/', $this->buf, $m, 0, $this->pos)) {
                    $this->readLine();
                    continue;
                }
            }
            return;
        }
    }

    /** Contenido hasta la comilla de cierre, incluida; conserva los escapes. */
    private function readQuoted(string $close): string
    {
        $backslash = $this->mysql && ($close === "'" || $close === '"');
        $stops = $backslash ? $close . '\\' : $close;
        $out = '';
        while (true) {
            $n = strcspn($this->buf, $stops, $this->pos);
            if ($n > 0) {
                $out .= substr($this->buf, $this->pos, $n);
                $this->pos += $n;
            }
            if ($this->pos >= strlen($this->buf)) {
                if (!$this->fill()) throw new RuntimeException('El volcado SQL está incompleto: hay un literal sin cerrar.');
                continue;
            }
            $this->ensure(2);
            $pair = substr($this->buf, $this->pos, 2);
            if ($pair[0] === '\\' || ($close !== ']' && $pair === $close . $close)) {
                $out .= $pair;
                $this->pos += strlen($pair);
                continue;
            }
            $this->pos++;
            return $out . $close;
        }
    }

    private function readLine(): string
    {
        $out = '';
        while (true) {
            $nl = strpos($this->buf, "\n", $this->pos);
            if ($nl !== false) {
                $out .= substr($this->buf, $this->pos, $nl - $this->pos);
                $this->pos = $nl + 1;
                return $out;
            }
            $out .= substr($this->buf, $this->pos);
            $this->pos = strlen($this->buf);
            if (!$this->fill()) return $out;
        }
    }

    private function readBlockComment(): string
    {
        $out = '/*';
        $this->pos += 2;
        while (true) {
            $end = strpos($this->buf, '*/', $this->pos);
            if ($end !== false) {
                $out .= substr($this->buf, $this->pos, $end - $this->pos + 2);
                $this->pos = $end + 2;
                return $out;
            }
            // Conserva el último byte: `*/` puede quedar partido entre bloques.
            $take = max(0, strlen($this->buf) - $this->pos - 1);
            $out .= substr($this->buf, $this->pos, $take);
            $this->pos += $take;
            if (!$this->fill()) throw new RuntimeException('El volcado SQL está incompleto: hay un comentario sin cerrar.');
        }
    }

    private function noteComment(string $line): void
    {
        $text = trim(ltrim(trim($line), '-'));
        if ($text === '') return;
        if (count($this->headComments) < 10) $this->headComments[] = $text;
        $this->lastComment = $text;
    }
}
