<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Token;

/**
 * WCAG contrast of the text and background pairs a palette paints, per colour scheme.
 */
class ContrastCheck
{
    public const MIN_RATIO = 4.5;

    public const MODES = ['light', 'dark'];

    /**
     * Text token => background token.
     */
    public const PAIRS = [
        ['color-fg', 'color-bg'],
        ['color-muted', 'color-bg'],
        ['color-fg', 'color-surface'],
        ['color-muted', 'color-surface'],
        ['color-on-primary', 'color-primary'],
        ['color-on-secondary', 'color-secondary'],
        ['color-on-tertiary', 'color-tertiary'],
    ];

    private const MAX_DEPTH = 8;

    public function __construct(
        private readonly TokenList $tokenList
    ) {
    }

    /**
     * One row per pair per mode. `ratio` is null when a side is missing or not a hex colour
     * (oklch(), color-mix()), so the pair could not be measured.
     *
     * @param array<string, string> $palette custom properties, `name => value` without `--`
     * @return list<array{foreground: string, background: string, mode: string, ratio: float|null}>
     */
    public function check(array $palette): array
    {
        $rows = [];
        foreach (self::PAIRS as [$foreground, $background]) {
            foreach (self::MODES as $mode) {
                $fg = $this->resolve($foreground, $mode, $palette);
                $bg = $this->resolve($background, $mode, $palette);
                $rows[] = [
                    'foreground' => $foreground,
                    'background' => $background,
                    'mode' => $mode,
                    'ratio' => $fg === null || $bg === null ? null : ColorMath::contrastRatio($fg, $bg),
                ];
            }
        }

        return $rows;
    }

    /**
     * The plain colour a token paints in one mode: `light-dark()` picks its half, `var()` follows
     * the palette (then its fallback, then the token's default).
     *
     * @param string $name
     * @param string $mode light or dark
     * @param array<string, string> $palette
     * @return string|null null when the token has no value
     */
    private function resolve(string $name, string $mode, array $palette): ?string
    {
        $value = $palette[$name] ?? $this->fallback($name, $mode);
        for ($depth = 0; $value !== null && $depth < self::MAX_DEPTH; $depth++) {
            $value = trim($value);
            $parts = ColorMath::lightDarkParts($value);
            if ($parts !== null) {
                $value = $parts[$mode];
                continue;
            }
            if (preg_match('/^var\(\s*--([\w-]+)\s*(?:,\s*(.+))?\)$/s', $value, $match)) {
                $value = $palette[$match[1]] ?? (($match[2] ?? '') !== '' ? $match[2] : $this->fallback($match[1], $mode));
                continue;
            }

            return $value;
        }

        return null;
    }

    /**
     * @param string $name
     * @param string $mode
     * @return string|null
     */
    private function fallback(string $name, string $mode): ?string
    {
        return $this->tokenList->get($name)?->lightDark[$mode] ?? null;
    }
}
