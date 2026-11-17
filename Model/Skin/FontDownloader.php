<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Skin;

use Magento\Framework\Filesystem\Driver\File;

/**
 * Turns a skin's `fonts` declaration into self hosted files: the woff2 files in the skin module's
 * `view/frontend/web/fonts` and one `@font-face` rule per file in its `web/css/module.css`, plus
 * the metric adjusted fallback face of each family that asks for one.
 *
 * The rules live between two marker comments, so the command can run again without touching the
 * CSS the skin author wrote around them. The approach follows hyva-fonts (hyva-modules-tailwind-js,
 * OSL-3.0); no code was copied.
 */
class FontDownloader
{
    public const START_MARKER = '/* nft-fonts:start (written by nebula:nft:skin-fonts:download) */';

    public const END_MARKER = '/* nft-fonts:end */';

    public function __construct(
        private readonly FontsourceClient $client,
        private readonly File $file,
        private readonly FallbackFace $fallbackFace
    ) {
    }

    /**
     * Download every declared file and rewrite the managed `@font-face` block.
     *
     * @param array<string,mixed> $fonts the skin manifest's normalised `fonts` value
     * @param string $moduleDir the skin module root
     * @param bool $force fetch files that already exist instead of keeping them
     * @return array{files: string[], skipped: string[], warnings: string[]} paths relative to the module
     * @throws \RuntimeException when a declared font cannot be fetched or the markers in module.css are unbalanced
     */
    public function download(array $fonts, string $moduleDir, bool $force = false): array
    {
        $result = ['files' => [], 'skipped' => [], 'warnings' => []];
        $fontDir = $moduleDir . '/view/frontend/web/fonts';
        $rules = [];
        $fallbacks = $this->fallbacks($fonts);

        foreach ($this->variants($fonts) as $family => $spec) {
            $id = strtolower(str_replace(' ', '-', $family));
            $meta = $this->client->metadata($id);
            foreach ($spec as [$subset, $weight, $style]) {
                $variant = $meta['variants'][(string) $weight][$style][$subset] ?? null;
                $url = $variant['url']['woff2'] ?? null;
                if ($url === null) {
                    $result['warnings'][] = sprintf('%s has no %s %d %s in woff2.', $family, $subset, $weight, $style);
                    continue;
                }

                $name = sprintf('%s-%s-%d-%s.woff2', $id, $subset, $weight, $style);
                $target = $fontDir . '/' . $name;
                if (!$force && $this->file->isExists($target)) {
                    $result['skipped'][] = 'view/frontend/web/fonts/' . $name;
                } else {
                    $this->file->isDirectory($fontDir) || $this->file->createDirectory($fontDir);
                    $this->file->filePutContents($target, $this->client->file($url));
                    $result['files'][] = 'view/frontend/web/fonts/' . $name;
                }

                $rules[] = $this->rule($family, $name, $weight, $style, $meta['unicodeRange'][$subset] ?? '');
            }

            if (isset($fallbacks[$family])) {
                $fallback = $this->fallbackRule($family, $spec, $fallbacks[$family], $meta);
                if ($fallback === null) {
                    $result['warnings'][] = sprintf('%s has no readable TrueType file, so no fallback face was written.', $family);
                } else {
                    $rules[] = $fallback;
                }
            }
        }

        if ($rules !== []) {
            $this->writeRules($moduleDir . '/view/frontend/web/css/module.css', $rules);
        }

        return $result;
    }

    /**
     * The files each family needs: the subset, weight and style combinations of its roles, each
     * role contributing its own cross product, so one role's weights never pair with another's styles.
     * Roles sharing a family fetch a shared file once.
     *
     * @param array<string,mixed> $fonts
     * @return array<string,array<string,array{0: string, 1: int, 2: string}>>
     */
    private function variants(array $fonts): array
    {
        $families = [];
        foreach ($fonts['roles'] ?? [] as $role) {
            if (!isset($role['download'])) {
                continue;
            }
            foreach ($role['download']['subsets'] as $subset) {
                foreach ($role['download']['weights'] as $weight) {
                    foreach ($role['download']['styles'] as $style) {
                        $families[$role['family']]["$subset-$weight-$style"] = [$subset, (int) $weight, $style];
                    }
                }
            }
        }
        foreach ($families as &$variants) {
            ksort($variants);
        }

        return $families;
    }

    /**
     * The declared fallbacks of each family that gets a fallback face: the first of its roles that
     * asks for one.
     *
     * @param array<string,mixed> $fonts
     * @return array<string,string[]>
     */
    private function fallbacks(array $fonts): array
    {
        $fallbacks = [];
        foreach ($fonts['roles'] ?? [] as $role) {
            if (!empty($role['download']['fallback']) && !isset($fallbacks[$role['family']])) {
                $fallbacks[$role['family']] = $role['fallbacks'] ?? [];
            }
        }

        return $fallbacks;
    }

    /**
     * The fallback face of a family, measured from the TrueType file of its regular face (400
     * normal when declared, else the first declared variant). Fontsource serves woff2 brotli
     * compressed, which PHP cannot read without an extension, so the ttf is fetched for this alone
     * and not kept.
     *
     * @param string $family
     * @param array<string,array{0: string, 1: int, 2: string}> $variants from `variants()`
     * @param string[] $fallbacks the declared fallbacks
     * @param array<string,mixed> $meta the Fontsource catalogue entry
     * @return string|null null when no ttf could be fetched or read
     */
    private function fallbackRule(string $family, array $variants, array $fallbacks, array $meta): ?string
    {
        $regular = array_filter($variants, static fn (array $variant): bool => $variant[1] === 400 && $variant[2] === 'normal');
        [$subset, $weight, $style] = reset($regular) ?: reset($variants);
        $url = $meta['variants'][(string) $weight][$style][$subset]['url']['ttf'] ?? null;
        if ($url === null) {
            return null;
        }

        try {
            return $this->fallbackFace->rule($family, $fallbacks, $this->client->file($url));
        } catch (\RuntimeException) {
            return null;
        }
    }

    private function rule(string $family, string $name, int $weight, string $style, string $range): string
    {
        $lines = [
            "    font-family: '$family';",
            "    font-style: $style;",
            "    font-weight: $weight;",
            '    font-display: swap;',
            "    src: url('../fonts/$name') format('woff2');",
        ];
        if ($range !== '') {
            $lines[] = "    unicode-range: $range;";
        }

        return "@font-face {\n" . implode("\n", $lines) . "\n}";
    }

    /**
     * @param string $cssPath the skin module's module.css
     * @param string[] $rules
     */
    private function writeRules(string $cssPath, array $rules): void
    {
        $block = self::START_MARKER . "\n" . implode("\n", $rules) . "\n" . self::END_MARKER . "\n";
        $css = $this->file->isExists($cssPath) ? $this->file->fileGetContents($cssPath) : '';

        $start = strpos($css, self::START_MARKER);
        $end = strpos($css, self::END_MARKER);
        if ($start !== false && $end !== false && $end > $start) {
            $css = substr($css, 0, $start) . $block . ltrim(substr($css, $end + strlen(self::END_MARKER)), "\n");
        } elseif ($start !== false || $end !== false) {
            throw new \RuntimeException(sprintf(
                'The nft-fonts markers in %s are unbalanced. Fix or remove them, then run the command again.',
                $cssPath
            ));
        } else {
            $css = $block . ($css === '' ? '' : "\n" . $css);
        }

        $dir = dirname($cssPath);
        $this->file->isDirectory($dir) || $this->file->createDirectory($dir);
        $this->file->filePutContents($cssPath, $css);
    }
}
