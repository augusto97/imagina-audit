<?php
/**
 * Imagen 1200×630 que muestran WhatsApp, LinkedIn o Slack al pegar el enlace de
 * un informe: dominio, nota y número de problemas, con el color de la marca.
 */
final class ShareImage {

    private const W = 1200;
    private const H = 630;
    private const LEVELS = ['critical' => [220, 38, 38], 'warning' => [217, 119, 6], 'good' => [16, 185, 129], 'excellent' => [5, 150, 105]];

    public static function available(): bool {
        return function_exists('imagettftext') && function_exists('imagepng') && is_file(self::font(true));
    }

    private static function font(bool $bold): string {
        return dirname(__DIR__) . '/data/fonts/Inter-' . ($bold ? 'Bold' : 'Regular') . '.otf';
    }

    /** @return string PNG. */
    public static function report(array $r): string {
        $im = imagecreatetruecolor(self::W, self::H);
        $c = fn(array $rgb) => imagecolorallocate($im, ...$rgb);
        imagefill($im, 0, 0, $c([255, 255, 255]));
        $ink = $c([15, 23, 42]);
        $muted = $c([91, 107, 130]);
        $level = self::LEVELS[$r['level']] ?? [100, 116, 139];

        imagefilledrectangle($im, 0, 0, self::W, 14, $c(self::brand()));
        self::text($im, ReportSummary::companyName(), 72, 104, 26, true, $ink, 640);
        self::text($im, Translator::t('email.share.kicker'), 72, 238, 25, false, $muted, 640);
        self::text($im, $r['domain'], 72, 312, 52, true, $ink, 640, 26);

        $parts = [];
        foreach (['critical', 'warning'] as $k) {
            $n = (int) ($r['issues'][$k] ?? 0);
            if ($n > 0) $parts[] = [Translator::t("email.share.$k" . ($n === 1 ? '_one' : ''), ['count' => $n]), self::LEVELS[$k]];
        }
        if (!$parts) $parts[] = [Translator::t('email.share.none'), self::LEVELS['good']];
        $y = 420;
        foreach ($parts as [$label, $rgb]) {
            imagefilledellipse($im, 84, $y - 11, 22, 22, $c($rgb));
            self::text($im, $label, 112, $y, 28, false, $ink, 600);
            $y += 54;
        }

        self::ring($im, 940, 330, 160, (int) $r['score'], $level);
        self::centered($im, (string) $r['score'], 940, 356, 92, $ink);
        self::centered($im, '/100', 940, 412, 24, $muted, false);
        self::centered($im, mb_strtoupper(mb_substr($label = Translator::t("email.level.{$r['level']}"), 0, 1)) . mb_substr($label, 1), 940, 560, 30, $c($level));

        ob_start();
        imagepng($im, null, 7);
        return (string) ob_get_clean();
    }

    /** Anillo dibujado al triple de tamaño: GD no suaviza los arcos. */
    private static function ring(GdImage $im, int $cx, int $cy, int $radius, int $score, array $rgb): void {
        $size = ($radius + 4) * 2;
        $big = imagecreatetruecolor($size * 3, $size * 3);
        $white = imagecolorallocate($big, 255, 255, 255);
        imagefill($big, 0, 0, $white);
        $mid = (int) ($size * 1.5);
        imagefilledellipse($big, $mid, $mid, $radius * 6, $radius * 6, imagecolorallocate($big, 226, 232, 240));
        $end = 270 + (int) round(max(0, min(100, $score)) * 3.6);
        if ($score >= 100) imagefilledellipse($big, $mid, $mid, $radius * 6, $radius * 6, imagecolorallocate($big, ...$rgb));
        elseif ($score > 0) imagefilledarc($big, $mid, $mid, $radius * 6, $radius * 6, 270, $end, imagecolorallocate($big, ...$rgb), IMG_ARC_PIE);
        imagefilledellipse($big, $mid, $mid, ($radius - 26) * 6, ($radius - 26) * 6, $white);
        imagecopyresampled($im, $big, $cx - intdiv($size, 2), $cy - intdiv($size, 2), 0, 0, $size, $size, $size * 3, $size * 3);
    }

    /** Escribe una línea; si no cabe la reduce hasta $min y después la recorta. */
    private static function text(GdImage $im, string $text, int $x, int $y, int $size, bool $bold, int $color, int $width, int $min = 20): void {
        $fits = fn(string $t, int $s) => self::width($t, $s, $bold) <= $width;
        while ($size > $min && !$fits($text, $size)) $size -= 2;
        if (!$fits($text, $size)) {
            while (mb_strlen($text) > 4 && !$fits("{$text}…", $size)) $text = mb_substr($text, 0, -1);
            $text .= '…';
        }
        imagettftext($im, $size, 0, $x, $y, $color, self::font($bold), $text);
    }

    private static function centered(GdImage $im, string $text, int $cx, int $y, int $size, int $color, bool $bold = true): void {
        imagettftext($im, $size, 0, (int) ($cx - self::width($text, $size, $bold) / 2), $y, $color, self::font($bold), $text);
    }

    private static function width(string $text, int $size, bool $bold): int {
        $b = imagettfbbox($size, 0, self::font($bold), $text);
        return (int) ($b[2] - $b[0]);
    }

    /** @return int[] Color de marca, o el azul por defecto. */
    private static function brand(): array {
        $hex = ltrim((string) ReportSummary::setting('brand_primary_color', '#3B82F6'), '#');
        if (!preg_match('/^[0-9a-f]{6}$/i', $hex)) $hex = '3B82F6';
        return array_map('hexdec', str_split($hex, 2));
    }
}
