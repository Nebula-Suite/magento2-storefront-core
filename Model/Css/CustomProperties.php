<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Css;

/**
 * The one way a storefront template hands a per-entity value to CSS: a custom property on the element.
 *
 * A template passes name => value pairs (`['--rating-value' => '60%']`) and one class in the stylesheet
 * reads them with var(). No template writes a declaration such as `width:` or `background-color:` from a
 * PHP value. Numbers are printed as numbers, url() values come from url(), and every other string goes
 * through ValueSanitizer, so no value can end the declaration or the attribute.
 */
class CustomProperties
{
    private const NAME = '/^--[a-z][a-z0-9-]*$/';

    /**
     * A style attribute with leading space, or '' when no property has a value.
     *
     * @param array<string, int|float|string|CssUrl|null> $properties
     * @return string
     */
    public static function attribute(array $properties): string
    {
        $declarations = self::declarations($properties);

        return $declarations === '' ? '' : ' style="' . $declarations . '"';
    }

    /**
     * The declarations alone, HTML attribute safe, for an element that also has static declarations.
     *
     * Null and empty values, and values the sanitiser empties, are left out, so the reading class's
     * var() fallback applies.
     *
     * @param array<string, int|float|string|CssUrl|null> $properties
     * @return string
     * @throws \InvalidArgumentException When a name is not a lower case custom property.
     */
    public static function declarations(array $properties): string
    {
        $out = [];
        foreach ($properties as $name => $value) {
            if (preg_match(self::NAME, $name) !== 1) {
                throw new \InvalidArgumentException(sprintf('"%s" is not a custom property name.', $name));
            }
            $css = match (true) {
                $value instanceof CssUrl => (string) $value,
                is_int($value) => (string) $value,
                is_float($value) => is_finite($value) ? rtrim(rtrim(sprintf('%.4F', $value), '0'), '.') : '',
                is_string($value) => ValueSanitizer::sanitize($value),
                default => '',
            };
            if ($css !== '') {
                $out[] = $name . ':' . $css;
            }
        }

        return htmlspecialchars(implode(';', $out), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /**
     * Wrap a URL for an image custom property, such as a swatch image.
     *
     * @param string $url
     * @return CssUrl|null Null for an empty URL, so the property is left out.
     */
    public static function url(string $url): ?CssUrl
    {
        return trim($url) === '' ? null : new CssUrl($url);
    }
}
