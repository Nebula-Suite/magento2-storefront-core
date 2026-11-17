<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Token;

use Nebula\NftCore\Model\Css\ValueSanitizer;

/**
 * Checks a raw token value against its type. An invalid value returns '' so the token is skipped
 * and the theme default stays, which is always better than emitting a broken custom property.
 */
final class ValueValidator
{
    private const LENGTH = '/^(?:0|-?(?:\d+|\d*\.\d+)(?:px|rem|em|%|ch|vw|vh|svh|dvh))$/';

    /**
     * @param Definition $definition
     * @param string $raw
     * @param list<string> $knownTokens token names a colour may point at with `var()`
     * @return string the value to write, or '' to skip the token
     */
    public static function validate(Definition $definition, string $raw, array $knownTokens = []): string
    {
        $trimmed = trim($raw);
        $value = ValueSanitizer::sanitize($trimmed);
        if ($value === '') {
            return '';
        }
        // A colour keeps the long standing repair behaviour; anything else the sanitiser had to
        // change was not a length or a shadow to begin with.
        if ($definition->type !== Definition::TYPE_COLOR && $value !== $trimmed) {
            return '';
        }

        return match ($definition->type) {
            // A token pointing at itself is a cycle the browser resolves to nothing.
            Definition::TYPE_COLOR => ColorMath::usable(
                $value,
                array_values(array_diff($knownTokens, [$definition->name]))
            ),
            Definition::TYPE_LENGTH => preg_match(self::LENGTH, $value) ? $value : '',
            Definition::TYPE_SHADOW => self::shadow($value),
            default => '',
        };
    }

    /**
     * A box shadow list, or `none`. Only what a shadow can contain passes: lengths, colours and the
     * `inset` keyword, separated by spaces and commas.
     *
     * @param string $value
     * @return string
     */
    private static function shadow(string $value): string
    {
        if ($value === 'none') {
            return $value;
        }

        return preg_match('/^[a-z0-9#.%(),\s\/-]+$/i', $value) && preg_match('/\d/', $value) ? $value : '';
    }
}
