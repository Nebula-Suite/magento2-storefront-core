<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Skin;

/**
 * Builds the metric adjusted fallback face of a webfont: an `@font-face` that reshapes a font the
 * visitor already has (Arial, Georgia, ...) to the width and vertical metrics of the webfont, so the
 * page does not shift when the `font-display: swap` face arrives.
 *
 * The metrics are read from the webfont's own TrueType file. Same technique as hyva-fonts
 * (hyva-modules-tailwind-js, OSL-3.0) and capsize; no code was copied.
 */
class FallbackFace
{
    /**
     * Fonts a fallback face can reshape: their local() names, units per em and the letter frequency
     * weighted advance width (see WEIGHTS), measured from the macOS copies with this class.
     * The Liberation, Tinos, Cousine and Gelasio names are metric compatible stand ins.
     */
    private const SYSTEM_FONTS = [
        'arial' => ['local' => ['Arial', 'Liberation Sans', 'Arimo'], 'unitsPerEm' => 2048, 'width' => 907],
        'times new roman' => ['local' => ['Times New Roman', 'Liberation Serif', 'Tinos'], 'unitsPerEm' => 2048, 'width' => 822],
        'georgia' => ['local' => ['Georgia', 'Gelasio'], 'unitsPerEm' => 2048, 'width' => 903],
        'courier new' => ['local' => ['Courier New', 'Liberation Mono', 'Cousine'], 'unitsPerEm' => 2048, 'width' => 1229],
        'verdana' => ['local' => ['Verdana'], 'unitsPerEm' => 2048, 'width' => 1044],
        'tahoma' => ['local' => ['Tahoma'], 'unitsPerEm' => 2048, 'width' => 914],
        'trebuchet ms' => ['local' => ['Trebuchet MS'], 'unitsPerEm' => 2048, 'width' => 932],
    ];

    private const ALIASES = [
        'helvetica' => 'arial',
        'sans-serif' => 'arial',
        'ui-sans-serif' => 'arial',
        'system-ui' => 'arial',
        'times' => 'times new roman',
        'serif' => 'times new roman',
        'ui-serif' => 'times new roman',
        'monospace' => 'courier new',
        'ui-monospace' => 'courier new',
    ];

    /**
     * English letter frequencies (per 100 letters) plus the space, roughly one per 4.7 letters.
     * Running text is what shifts, so its average width is what has to match.
     */
    private const WEIGHTS = [
        ' ' => 21.0, 'a' => 8.167, 'b' => 1.492, 'c' => 2.782, 'd' => 4.253, 'e' => 12.702,
        'f' => 2.228, 'g' => 2.015, 'h' => 6.094, 'i' => 6.966, 'j' => 0.153, 'k' => 0.772,
        'l' => 4.025, 'm' => 2.406, 'n' => 6.749, 'o' => 7.507, 'p' => 1.929, 'q' => 0.095,
        'r' => 5.987, 's' => 6.327, 't' => 9.056, 'u' => 2.758, 'v' => 0.978, 'w' => 2.360,
        'x' => 0.150, 'y' => 1.974, 'z' => 0.074,
    ];

    private const USE_TYPO_METRICS = 1 << 7;

    /**
     * The family name of the fallback face for a webfont.
     *
     * @param string $family the webfont family
     * @return string
     */
    public static function familyName(string $family): string
    {
        return $family . ' fallback';
    }

    /**
     * The system font a fallback face would reshape: the first of the declared fallbacks that is
     * known by name, else the first generic family's stand in.
     *
     * @param string[] $fallbacks the role's declared fallbacks
     * @return array{local: string[], unitsPerEm: int, width: int}|null null when none is known
     */
    public static function systemFont(array $fallbacks): ?array
    {
        $names = array_map('strtolower', $fallbacks);
        foreach ($names as $name) {
            if (isset(self::SYSTEM_FONTS[$name])) {
                return self::SYSTEM_FONTS[$name];
            }
        }
        foreach ($names as $name) {
            if (isset(self::ALIASES[$name])) {
                return self::SYSTEM_FONTS[self::ALIASES[$name]];
            }
        }

        return null;
    }

    /**
     * The fallback `@font-face` rule for a webfont.
     *
     * @param string $family the webfont family
     * @param string[] $fallbacks the role's declared fallbacks
     * @param string $ttf the bytes of the webfont as TrueType or OpenType
     * @return string|null null when no fallback is known or the file cannot be read
     */
    public function rule(string $family, array $fallbacks, string $ttf): ?string
    {
        $system = self::systemFont($fallbacks);
        $metrics = $system === null ? null : $this->metrics($ttf);
        if ($system === null || $metrics === null) {
            return null;
        }

        $sizeAdjust = ($metrics['width'] / $metrics['unitsPerEm']) / ($system['width'] / $system['unitsPerEm']);
        $em = $metrics['unitsPerEm'] * $sizeAdjust;
        $local = implode(', ', array_map(static fn (string $name): string => "local('$name')", $system['local']));

        return "@font-face {\n" . implode("\n", [
            "    font-family: '" . self::familyName($family) . "';",
            "    src: $local;",
            '    size-adjust: ' . $this->percent($sizeAdjust) . ';',
            '    ascent-override: ' . $this->percent($metrics['ascent'] / $em) . ';',
            '    descent-override: ' . $this->percent(abs($metrics['descent']) / $em) . ';',
            '    line-gap-override: ' . $this->percent($metrics['lineGap'] / $em) . ';',
        ]) . "\n}";
    }

    /**
     * Units per em, the vertical metrics a browser builds line boxes from, and the weighted
     * average advance width of a TrueType or OpenType file.
     *
     * @param string $font the file's bytes
     * @return array{unitsPerEm: int, ascent: int, descent: int, lineGap: int, width: int}|null null when unreadable
     */
    public function metrics(string $font): ?array
    {
        $tables = $this->tables($font);
        if (!isset($tables['head'], $tables['hhea'], $tables['hmtx'], $tables['cmap'])) {
            return null;
        }

        $unitsPerEm = $this->u16($tables['head'], 18);
        $width = $this->averageWidth($tables);
        if ($unitsPerEm === 0 || $width === null) {
            return null;
        }

        // USE_TYPO_METRICS says the OS/2 typo values are the intended ones; otherwise browsers use hhea.
        $os2 = $tables['OS/2'] ?? '';
        $typo = strlen($os2) >= 74 && ($this->u16($os2, 62) & self::USE_TYPO_METRICS);
        [$source, $at] = $typo ? [$os2, 68] : [$tables['hhea'], 4];

        return [
            'unitsPerEm' => $unitsPerEm,
            'ascent' => $this->i16($source, $at),
            'descent' => $this->i16($source, $at + 2),
            'lineGap' => $this->i16($source, $at + 4),
            'width' => $width,
        ];
    }

    /**
     * @param string $font
     * @return array<string,string> table bytes by tag
     */
    private function tables(string $font): array
    {
        if (strlen($font) < 12 || !in_array(substr($font, 0, 4), ["\x00\x01\x00\x00", 'OTTO', 'true'], true)) {
            return [];
        }

        $tables = [];
        $count = $this->u16($font, 4);
        for ($i = 0; $i < $count; $i++) {
            $record = 12 + 16 * $i;
            if ($record + 16 > strlen($font)) {
                break;
            }
            $tables[substr($font, $record, 4)] = substr($font, $this->u32($font, $record + 8), $this->u32($font, $record + 12));
        }

        return $tables;
    }

    /**
     * @param array<string,string> $tables
     * @return int|null null when the font maps none of the weighted characters
     */
    private function averageWidth(array $tables): ?int
    {
        $metricCount = $this->u16($tables['hhea'], 34);
        $hmtx = $tables['hmtx'];
        $total = 0.0;
        $weight = 0.0;

        foreach (self::WEIGHTS as $char => $frequency) {
            $glyph = $this->glyph($tables['cmap'], ord($char));
            if ($glyph === 0 || $metricCount === 0) {
                continue;
            }
            // Glyphs past the last long metric share its advance width.
            $total += $this->u16($hmtx, 4 * min($glyph, $metricCount - 1)) * $frequency;
            $weight += $frequency;
        }

        return $weight > 0 ? (int) round($total / $weight) : null;
    }

    /**
     * The glyph id of a code point through the font's Unicode cmap (format 4 or 12), 0 when unmapped.
     */
    private function glyph(string $cmap, int $code): int
    {
        $count = $this->u16($cmap, 2);
        for ($i = 0; $i < $count; $i++) {
            $platform = $this->u16($cmap, 4 + 8 * $i);
            $encoding = $this->u16($cmap, 6 + 8 * $i);
            if ($platform !== 0 && !($platform === 3 && in_array($encoding, [1, 10], true))) {
                continue;
            }
            $table = substr($cmap, $this->u32($cmap, 8 + 8 * $i));
            $glyph = match ($this->u16($table, 0)) {
                4 => $this->format4($table, $code),
                12 => $this->format12($table, $code),
                default => null,
            };
            if ($glyph !== null) {
                return $glyph;
            }
        }

        return 0;
    }

    private function format4(string $table, int $code): int
    {
        $segments = $this->u16($table, 6) / 2;
        $ends = 14;
        $starts = $ends + 2 * $segments + 2;
        $deltas = $starts + 2 * $segments;
        $offsets = $deltas + 2 * $segments;

        for ($s = 0; $s < $segments; $s++) {
            if ($this->u16($table, $ends + 2 * $s) < $code) {
                continue;
            }
            $start = $this->u16($table, $starts + 2 * $s);
            if ($start > $code) {
                return 0;
            }
            $delta = $this->u16($table, $deltas + 2 * $s);
            $rangeOffset = $this->u16($table, $offsets + 2 * $s);
            if ($rangeOffset === 0) {
                return ($code + $delta) & 0xFFFF;
            }
            $glyph = $this->u16($table, $offsets + 2 * $s + $rangeOffset + 2 * ($code - $start));

            return $glyph === 0 ? 0 : ($glyph + $delta) & 0xFFFF;
        }

        return 0;
    }

    private function format12(string $table, int $code): int
    {
        $groups = $this->u32($table, 12);
        for ($g = 0; $g < $groups; $g++) {
            $at = 16 + 12 * $g;
            $start = $this->u32($table, $at);
            if ($code >= $start && $code <= $this->u32($table, $at + 4)) {
                return $this->u32($table, $at + 8) + $code - $start;
            }
        }

        return 0;
    }

    private function percent(float $ratio): string
    {
        return rtrim(rtrim(number_format($ratio * 100, 2, '.', ''), '0'), '.') . '%';
    }

    private function u16(string $bytes, int $at): int
    {
        return strlen($bytes) >= $at + 2 ? unpack('n', $bytes, $at)[1] : 0;
    }

    private function i16(string $bytes, int $at): int
    {
        $value = $this->u16($bytes, $at);

        return $value >= 0x8000 ? $value - 0x10000 : $value;
    }

    private function u32(string $bytes, int $at): int
    {
        return strlen($bytes) >= $at + 4 ? unpack('N', $bytes, $at)[1] : 0;
    }
}
