<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Css;

/**
 * Reduces a configured or per-entity value to characters that cannot leave a CSS declaration.
 */
class ValueSanitizer
{
    /**
     * Strip anything outside the character set of a CSS value (colours, lengths,
     * functions) so it cannot terminate the declaration or the style attribute.
     * Allows hex, rgb()/hsl()/oklch()/color-mix()/light-dark()/var(), numeric
     * units, and the separators they need (space, comma, slash, percent, dot).
     * `+` and `*` are kept only inside calc()/clamp()/min()/max(), where they are maths.
     * Comment delimiters are removed everywhere.
     *
     * @param string $raw
     * @return string Empty when nothing usable is left.
     */
    public static function sanitize(string $raw): string
    {
        $raw = trim($raw);

        if ($raw === '') {
            return '';
        }

        $allowed = (string) preg_replace('/[^#a-zA-Z0-9(),.%\/ +*-]/', '', $raw);

        return self::stripComments(self::keepMathOperators($allowed));
    }

    /**
     * Remove every `/*` and `*` + `/` until none is left, since removing one can join its neighbours into another.
     *
     * @param string $value
     * @return string
     */
    private static function stripComments(string $value): string
    {
        do {
            $value = str_replace(['/*', '*/'], '', $value, $count);
        } while ($count > 0);

        return $value;
    }

    /**
     * Drop every `+` and `*` that is not directly inside a CSS maths function or a bracket within one.
     *
     * @param string $value
     * @return string
     */
    private static function keepMathOperators(string $value): string
    {
        /** @var bool[] $isMath one entry per open bracket */
        $isMath = [];
        $out = '';
        $length = strlen($value);
        for ($i = 0; $i < $length; $i++) {
            $char = $value[$i];
            if ($char === '(') {
                preg_match('/[a-z-]*$/i', $out, $name);
                $function = strtolower($name[0]);
                $isMath[] = in_array($function, ['calc', 'clamp', 'min', 'max'], true)
                    || ($function === '' && end($isMath) === true);
            } elseif ($char === ')') {
                array_pop($isMath);
            } elseif (($char === '+' || $char === '*') && end($isMath) !== true) {
                continue;
            }
            $out .= $char;
        }

        return $out;
    }
}
