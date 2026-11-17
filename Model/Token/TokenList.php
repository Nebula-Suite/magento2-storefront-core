<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Token;

/**
 * Every design token a store can edit. Free ships the five brand colours below; nft-pro adds its
 * tokens through the `tokens` argument in its `di.xml`, so a token is a config entry, not code.
 */
class TokenList
{
    /** @var array<string, array<string, mixed>> */
    private const FREE = [
        'color-primary' => [
            'label' => 'Primary Brand Color',
            'type' => Definition::TYPE_COLOR,
            'configPath' => 'nebula_nft/appearance/primary_color',
            'withOnColor' => true,
            'sortOrder' => 10,
        ],
        'color-secondary' => [
            'label' => 'Secondary Brand Color',
            'type' => Definition::TYPE_COLOR,
            'configPath' => 'nebula_nft/appearance/secondary_color',
            'withOnColor' => true,
            'sortOrder' => 20,
        ],
        'color-tertiary' => [
            'label' => 'Tertiary Brand Color',
            'type' => Definition::TYPE_COLOR,
            'configPath' => 'nebula_nft/appearance/tertiary_color',
            'withOnColor' => true,
            'sortOrder' => 30,
        ],
        'color-bg' => [
            'label' => 'Body Background Color',
            'type' => Definition::TYPE_COLOR,
            'configPath' => 'nebula_nft/appearance/background_color',
            'lightDark' => ['light' => '#f7f7f0', 'dark' => '#0b0f19'],
            'sortOrder' => 40,
        ],
        'color-surface' => [
            'label' => 'Surface Color',
            'type' => Definition::TYPE_COLOR,
            'configPath' => 'nebula_nft/appearance/surface_color',
            'lightDark' => ['light' => '#ffffff', 'dark' => '#111827'],
            'sortOrder' => 50,
        ],
        'color-fg' => [
            'label' => 'Text Color',
            'type' => Definition::TYPE_COLOR,
            'configPath' => 'nebula_nft/tokens/color_fg',
            'lightDark' => ['light' => '#111827', 'dark' => '#f3f4f6'],
            'lightDarkRole' => 'text',
            'sortOrder' => 110,
        ],
        'color-muted' => [
            'label' => 'Muted Text Color',
            'type' => Definition::TYPE_COLOR,
            'configPath' => 'nebula_nft/tokens/color_muted',
            'lightDark' => ['light' => '#4b5563', 'dark' => '#b9c2cf'],
            'lightDarkRole' => 'text',
            'sortOrder' => 120,
        ],
        'color-border' => [
            'label' => 'Border Color',
            'type' => Definition::TYPE_COLOR,
            'configPath' => 'nebula_nft/tokens/color_border',
            'sortOrder' => 130,
        ],
        'radius-control' => [
            'label' => 'Control Corner Radius',
            'type' => Definition::TYPE_LENGTH,
            'configPath' => 'nebula_nft/tokens/radius_control',
            'group' => 'shape',
            'sortOrder' => 210,
        ],
        'radius-surface' => [
            'label' => 'Card Corner Radius',
            'type' => Definition::TYPE_LENGTH,
            'configPath' => 'nebula_nft/tokens/radius_surface',
            'group' => 'shape',
            'sortOrder' => 220,
        ],
        'shadow-card' => [
            'label' => 'Card Shadow',
            'type' => Definition::TYPE_SHADOW,
            'configPath' => 'nebula_nft/tokens/shadow_card',
            'group' => 'shape',
            'sortOrder' => 230,
        ],
        'shadow-pop' => [
            'label' => 'Popover Shadow',
            'type' => Definition::TYPE_SHADOW,
            'configPath' => 'nebula_nft/tokens/shadow_pop',
            'group' => 'shape',
            'sortOrder' => 240,
        ],
    ];

    /** Config group the generated admin fields live in. */
    public const CONFIG_GROUP_PATH = 'nebula_nft/tokens';

    /** @var array<string, Definition>|null */
    private ?array $definitions = null;

    /**
     * @param array<string, array<string, mixed>> $tokens extra tokens keyed by name; a key that
     *        matches a Free token replaces it
     */
    public function __construct(
        private readonly array $tokens = []
    ) {
    }

    /**
     * Every token, in sort order.
     *
     * @return array<string, Definition>
     */
    public function all(): array
    {
        if ($this->definitions === null) {
            $definitions = [];
            foreach (array_replace(self::FREE, $this->tokens) as $name => $spec) {
                $definitions[(string) $name] = $this->definition((string) $name, $spec);
            }
            uasort($definitions, static fn (Definition $a, Definition $b): int => $a->sortOrder <=> $b->sortOrder);
            $this->definitions = $definitions;
        }

        return $this->definitions;
    }

    /**
     * @param string $name
     * @return Definition|null
     */
    public function get(string $name): ?Definition
    {
        return $this->all()[$name] ?? null;
    }

    /**
     * @param string $name
     * @param array<string, mixed> $spec
     * @return Definition
     */
    private function definition(string $name, array $spec): Definition
    {
        return new Definition(
            $name,
            (string) ($spec['label'] ?? $name),
            (string) ($spec['type'] ?? Definition::TYPE_COLOR),
            (string) ($spec['configPath'] ?? ''),
            array_values(array_map('strval', (array) ($spec['aliases'] ?? []))),
            (bool) ($spec['withOnColor'] ?? false),
            isset($spec['lightDark']['light'], $spec['lightDark']['dark'])
                ? ['light' => (string) $spec['lightDark']['light'], 'dark' => (string) $spec['lightDark']['dark']]
                : null,
            (string) ($spec['group'] ?? 'colors'),
            (int) ($spec['sortOrder'] ?? 1000),
            (string) ($spec['comment'] ?? ''),
            (string) ($spec['lightDarkRole'] ?? 'background')
        );
    }
}
