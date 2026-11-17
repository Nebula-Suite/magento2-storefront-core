<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Token;

use InvalidArgumentException;

/**
 * One editable design token: the custom property it writes, how its value is checked, and where a
 * store keeps it.
 */
final class Definition
{
    public const TYPE_COLOR = 'color';
    public const TYPE_LENGTH = 'length';
    public const TYPE_SHADOW = 'shadow';

    private const TYPES = [self::TYPE_COLOR, self::TYPE_LENGTH, self::TYPE_SHADOW];
    private const NAME_PATTERN = '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/';

    /**
     * @param string $name custom property without the leading `--`, e.g. `color-primary`
     * @param string $configPath where a store keeps its value; '' for a token only a campaign sets
     * @param list<string> $aliases older names kept live as `var(--<name>)`
     * @param bool $withOnColor also write `--color-on-<suffix>`, a readable text colour on top of it
     * @param array{light: string, dark: string}|null $lightDark wrap a single colour in
     *        `light-dark()` with these as the other mode's default
     * @param string $lightDarkRole `background` puts a dark colour in the dark slot, `text` puts a
     *        light colour there, because light text belongs to dark mode
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $type,
        public readonly string $configPath = '',
        public readonly array $aliases = [],
        public readonly bool $withOnColor = false,
        public readonly ?array $lightDark = null,
        public readonly string $group = 'colors',
        public readonly int $sortOrder = 0,
        public readonly string $comment = '',
        public readonly string $lightDarkRole = 'background'
    ) {
        if (!preg_match(self::NAME_PATTERN, $name)) {
            throw new InvalidArgumentException(sprintf('Token name "%s" is not a custom property name.', $name));
        }
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException(sprintf('Token "%s" has unknown type "%s".', $name, $type));
        }
        foreach ($aliases as $alias) {
            if (!preg_match(self::NAME_PATTERN, $alias)) {
                throw new InvalidArgumentException(sprintf('Alias "%s" of token "%s" is not a custom property name.', $alias, $name));
            }
        }
    }

    /**
     * The `--color-on-*` name written next to a colour token, e.g. `color-on-primary`.
     *
     * @return string
     */
    public function onColorName(): string
    {
        return 'color-on-' . preg_replace('/^color-/', '', $this->name);
    }
}
