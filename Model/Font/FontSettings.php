<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Font;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Turns the font fields of Stores > Configuration > Nebula Frontend Theme > Appearance into
 * fylgja/fonts-provider families, one per role whose family name is filled in.
 */
class FontSettings
{
    public const ROLES = ['heading' => 'Heading font', 'body' => 'Body font'];

    public const FIELDS = ['family', 'provider', 'file', 'weights', 'styles', 'fallback', 'preload'];

    public const PATH_PREFIX = 'nebula_nft/appearance/';

    public const LOCAL_DIR = 'local';

    public function __construct(private readonly ScopeConfigInterface $scopeConfig)
    {
    }

    /**
     * The config path of one font field.
     *
     * @param string $role a key of ROLES
     * @param string $field one of FIELDS
     * @return string
     */
    public static function path(string $role, string $field): string
    {
        return self::PATH_PREFIX . $role . '_font_' . $field;
    }

    /**
     * Whether a config path belongs to one of the font fields.
     *
     * @param string $path
     * @return bool
     */
    public static function isFontPath(string $path): bool
    {
        return preg_match('#^' . preg_quote(self::PATH_PREFIX, '#') . '(?:heading|body)_font_#', $path) === 1;
    }

    /**
     * The library families for a scope, keyed by role.
     *
     * @param string $scopeType a ScopeConfigInterface scope type
     * @param int $scopeId
     * @param array<string,array<string,mixed>> $override field values by role, in place of the stored ones (the form being saved)
     * @return array<string,array<string,mixed>>
     */
    public function families(string $scopeType, int $scopeId, array $override = []): array
    {
        $families = [];
        foreach (array_keys(self::ROLES) as $role) {
            $values = [];
            foreach (self::FIELDS as $field) {
                $values[$field] = array_key_exists($field, $override[$role] ?? [])
                    ? $override[$role][$field]
                    : $this->scopeConfig->getValue(self::path($role, $field), $scopeType, $scopeId);
            }
            $family = $this->family($role, $values);
            if ($family !== null) {
                $families[$role] = $family;
            }
        }

        return $families;
    }

    /**
     * @param string $role
     * @param array<string,mixed> $values
     * @return array<string,mixed>|null null when the role keeps the skin's font
     */
    private function family(string $role, array $values): ?array
    {
        $name = trim((string) $values['family']);
        if ($name === '') {
            return null;
        }

        $provider = (string) ($values['provider'] ?: 'fontsource');
        $weights = $this->weights((string) $values['weights']);
        $styles = $this->list($values['styles']) ?: ['normal'];
        $family = [
            'name' => $name,
            'provider' => $provider,
            'cssVariable' => '--font-' . $role,
            'fallbacks' => [(string) ($values['fallback'] ?: 'sans-serif')],
            'preload' => (string) $values['preload'] !== '0',
        ];

        if ($provider !== 'local') {
            return $family + ['weights' => $weights, 'styles' => $styles];
        }

        $file = trim((string) $values['file']);
        $variants = [];
        foreach ($styles as $style) {
            $variants[] = [
                'src' => $file === '' ? [] : [self::LOCAL_DIR . '/' . $file],
                'weight' => $weights[0] ?? '400',
                'style' => $style,
            ];
        }

        return $family + ['variants' => $variants];
    }

    /**
     * "400, 700" lists single weights, "100 900" is the range of a variable font.
     *
     * @param string $value
     * @return list<string>
     */
    private function weights(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $w): bool => $w !== ''));
    }

    /**
     * @param mixed $value a multiselect value, stored comma separated
     * @return list<string>
     */
    private function list(mixed $value): array
    {
        $items = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_filter(array_map('trim', array_map('strval', $items)), static fn (string $i): bool => $i !== ''));
    }
}
