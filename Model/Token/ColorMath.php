<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Token;

/**
 * Colour helpers shared by the token pipeline and `ThemeConfig`.
 */
final class ColorMath
{
    private const COLOR_FUNCTIONS = 'rgba?|hsla?|hwb|lab|lch|oklab|oklch|color|color-mix';

    /**
     * The CSS named colours plus transparent and currentcolor, lower case.
     *
     * @var string[]
     */
    private const KEYWORDS = [
        'aliceblue', 'antiquewhite', 'aqua', 'aquamarine', 'azure', 'beige', 'bisque', 'black', 'blanchedalmond',
        'blue', 'blueviolet', 'brown', 'burlywood', 'cadetblue', 'chartreuse', 'chocolate', 'coral',
        'cornflowerblue', 'cornsilk', 'crimson', 'cyan', 'darkblue', 'darkcyan', 'darkgoldenrod', 'darkgray',
        'darkgreen', 'darkgrey', 'darkkhaki', 'darkmagenta', 'darkolivegreen', 'darkorange', 'darkorchid',
        'darkred', 'darksalmon', 'darkseagreen', 'darkslateblue', 'darkslategray', 'darkslategrey', 'darkturquoise',
        'darkviolet', 'deeppink', 'deepskyblue', 'dimgray', 'dimgrey', 'dodgerblue', 'firebrick', 'floralwhite',
        'forestgreen', 'fuchsia', 'gainsboro', 'ghostwhite', 'gold', 'goldenrod', 'gray', 'green', 'greenyellow',
        'grey', 'honeydew', 'hotpink', 'indianred', 'indigo', 'ivory', 'khaki', 'lavender', 'lavenderblush',
        'lawngreen', 'lemonchiffon', 'lightblue', 'lightcoral', 'lightcyan', 'lightgoldenrodyellow', 'lightgray',
        'lightgreen', 'lightgrey', 'lightpink', 'lightsalmon', 'lightseagreen', 'lightskyblue', 'lightslategray',
        'lightslategrey', 'lightsteelblue', 'lightyellow', 'lime', 'limegreen', 'linen', 'magenta', 'maroon',
        'mediumaquamarine', 'mediumblue', 'mediumorchid', 'mediumpurple', 'mediumseagreen', 'mediumslateblue',
        'mediumspringgreen', 'mediumturquoise', 'mediumvioletred', 'midnightblue', 'mintcream', 'mistyrose',
        'moccasin', 'navajowhite', 'navy', 'oldlace', 'olive', 'olivedrab', 'orange', 'orangered', 'orchid',
        'palegoldenrod', 'palegreen', 'paleturquoise', 'palevioletred', 'papayawhip', 'peachpuff', 'peru', 'pink',
        'plum', 'powderblue', 'purple', 'rebeccapurple', 'red', 'rosybrown', 'royalblue', 'saddlebrown', 'salmon',
        'sandybrown', 'seagreen', 'seashell', 'sienna', 'silver', 'skyblue', 'slateblue', 'slategray', 'slategrey',
        'snow', 'springgreen', 'steelblue', 'tan', 'teal', 'thistle', 'tomato', 'turquoise', 'violet', 'wheat',
        'white', 'whitesmoke', 'yellow', 'yellowgreen', 'transparent', 'currentcolor',
    ];

    /**
     * Normalise a configured colour, or return '' so the declaration is skipped.
     *
     * WHY THIS IS NOT JUST SANITISING. `ValueSanitizer::sanitize()` answers "can this
     * break out of the style attribute". It does not answer "is this a colour", and
     * for a token the second question is the one that matters, because an INVALID
     * value is strictly worse than no value at all.
     *
     * Found on 2026-08-14 on a live store whose three brand colours were stored as
     * `0C640D`, `527BCB`, `ED9702` — hex with the `#` left off, which is exactly what
     * a merchant types into a free-text field labelled "Primary Brand Color". Every
     * one passed the sanitiser unchanged and was emitted verbatim.
     *
     * The damage was not one wrong colour. `--color-primary` went invalid, so
     * `bg-primary` computed to transparent; `contrast()` could not parse it
     * either, so it fell back to white; and the storefront's `--color-primary-hover`
     * and `--color-accent` are both derived FROM that token via `color-mix()` and
     * `oklch(from ...)`, so they died with it. The visible result was white text on a
     * transparent background: every primary button on the site, including Sign In on
     * the login page, was invisible while remaining clickable.
     *
     * So a bare hex is repaired — it is unambiguous and it is the common mistake —
     * and anything still not recognisable as a colour is dropped rather than emitted,
     * which leaves the skin's own token in place and the button visible. Failing back
     * to the default is a wrong colour; failing forward with an invalid one is an
     * invisible interface.
     *
     * @param string $value
     * @param list<string> $knownTokens token names a `var()` may point at
     * @return string
     */
    public static function usable(string $value, array $knownTokens = []): string
    {
        if ($value === '') {
            return '';
        }

        // A bare hex: 3, 4, 6 or 8 digits, as every colour picker and every merchant
        // writes it when the field does not insist on the hash.
        if (preg_match('/^(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value)) {
            return '#' . $value;
        }

        $lightDark = self::lightDarkParts($value);
        if ($lightDark !== null) {
            return self::isColor($lightDark['light'], $knownTokens) && self::isColor($lightDark['dark'], $knownTokens)
                ? $value
                : '';
        }

        return self::isColor($value, $knownTokens) ? $value : '';
    }

    /**
     * Whether a value is a single CSS colour. A `var()` counts only when it names a known token:
     * whether any other custom property exists, and holds a colour, is only known in the browser,
     * so a typo like `var(--nope)` would otherwise be saved and emitted as an invalid token.
     *
     * @param string $value
     * @param list<string> $knownTokens
     * @return bool
     */
    private static function isColor(string $value, array $knownTokens): bool
    {
        if (preg_match('/^var\(\s*--([a-z0-9-]+)\s*\)$/i', $value, $match)) {
            return in_array(strtolower($match[1]), $knownTokens, true);
        }

        return preg_match('/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value)
            || preg_match('/^(?:' . self::COLOR_FUNCTIONS . ')\(.*\)$/i', $value)
            || in_array(strtolower($value), self::KEYWORDS, true);
    }

    /**
     * Readable text colour for text on the given colour: whichever of #ffffff and #111111 has the
     * higher WCAG contrast ratio. A `light-dark()` pair gets a pair. Falls back to white for colours
     * we cannot parse here (e.g. oklch()).
     *
     * @param string $color
     * @return string
     */
    public static function contrast(string $color): string
    {
        $parts = self::lightDarkParts($color);
        if ($parts !== null) {
            return 'light-dark(' . self::contrast($parts['light']) . ', ' . self::contrast($parts['dark']) . ')';
        }

        $luminance = self::luminance($color);
        if ($luminance === null) {
            return '#ffffff';
        }

        $onWhite = 1.05 / ($luminance + 0.05);
        $onDark = ($luminance + 0.05) / ((float) self::luminance('#111111') + 0.05);

        return $onDark > $onWhite ? '#111111' : '#ffffff';
    }

    /**
     * The two halves of a top-level `light-dark(light, dark)` expression.
     *
     * @param string $value
     * @return array{light: string, dark: string}|null null when the value is not one
     */
    public static function lightDarkParts(string $value): ?array
    {
        $value = trim($value);
        if (!str_starts_with($value, 'light-dark(') || !str_ends_with($value, ')')) {
            return null;
        }

        $inner = substr($value, strlen('light-dark('), -1);
        $depth = 0;
        $commas = [];
        foreach (str_split($inner) as $i => $char) {
            $depth += match ($char) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            if ($depth < 0) {
                return null;
            }
            if ($char === ',' && $depth === 0) {
                $commas[] = $i;
            }
        }
        if ($depth !== 0 || count($commas) !== 1) {
            return null;
        }

        $light = trim(substr($inner, 0, $commas[0]));
        $dark = trim(substr($inner, $commas[0] + 1));

        return $light === '' || $dark === '' ? null : ['light' => $light, 'dark' => $dark];
    }

    /**
     * Wrap a configured color with light-dark() fallback for light/dark mode.
     * If the value is already a light-dark() expression, leave it untouched.
     * If single color:
     *   - If light (luminance > 0.5 or unparsed non-dark): light-dark(configured, defaultDark)
     *   - If dark (luminance <= 0.5): light-dark(defaultLight, configured)
     */
    public static function wrapLightDark(string $color, string $defaultDark, string $defaultLight): string
    {
        if (str_starts_with($color, 'light-dark(')) {
            return $color;
        }

        $rgb = self::hexToRgb($color);
        if ($rgb !== null) {
            $channels = array_map(static function (int $value): float {
                $channel = $value / 255;
                return $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
            }, $rgb);
            $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
            if ($luminance <= 0.5) {
                return "light-dark({$defaultLight}, {$color})";
            }
        }

        return "light-dark({$color}, {$defaultDark})";
    }

    /**
     * `wrapLightDark()` for a text colour: a light colour is the dark mode value, a dark colour the
     * light mode value.
     *
     * @param string $color
     * @param string $defaultDark
     * @param string $defaultLight
     * @return string
     */
    public static function wrapLightDarkText(string $color, string $defaultDark, string $defaultLight): string
    {
        if (str_starts_with($color, 'light-dark(')) {
            return $color;
        }

        $luminance = self::luminance($color);

        return $luminance !== null && $luminance > 0.5
            ? "light-dark({$defaultLight}, {$color})"
            : "light-dark({$color}, {$defaultDark})";
    }

    /**
     * WCAG relative luminance of a hex colour, or null when it is not a hex colour.
     *
     * @param string $color
     * @return float|null
     */
    public static function luminance(string $color): ?float
    {
        $rgb = self::hexToRgb($color);
        if ($rgb === null) {
            return null;
        }
        $channels = array_map(static function (int $value): float {
            $channel = $value / 255;
            return $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * WCAG 2 contrast ratio between two hex colours, from 1 to 21, or null when either is not a
     * hex colour. The one WCAG implementation: campaign saves and the skin contrast gate call it.
     *
     * @param string $foreground
     * @param string $background
     * @return float|null
     */
    public static function contrastRatio(string $foreground, string $background): ?float
    {
        $a = self::luminance($foreground);
        $b = self::luminance($background);
        if ($a === null || $b === null) {
            return null;
        }

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * @return array{0:int,1:int,2:int}|null
     */
    public static function hexToRgb(string $color): ?array
    {
        $hex = ltrim($color, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
            return null;
        }

        return [
            (int) hexdec(substr($hex, 0, 2)),
            (int) hexdec(substr($hex, 2, 2)),
            (int) hexdec(substr($hex, 4, 2)),
        ];
    }
}
