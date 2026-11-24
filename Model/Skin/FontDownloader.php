<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Skin;

use Fylgja\FontsProvider\DownloadStatus;
use Fylgja\FontsProvider\Options;
use Fylgja\FontsProvider\Render\CssRenderer;
use Fylgja\FontsProvider\ResolvedFamily;
use Magento\Framework\Filesystem\Driver\File;

/**
 * Turns a skin's `fonts` declaration into self hosted files: the woff2 files in the skin module's
 * `view/frontend/web/fonts` and one `@font-face` rule per file in its `web/css/module.css`, plus
 * the metric adjusted fallback face of each family that asks for one. Fetching, measuring and the
 * fallback face come from fylgja/fonts-provider.
 *
 * The rules live between two marker comments, so the command can run again without touching the
 * CSS the skin author wrote around them.
 */
class FontDownloader
{
    public const START_MARKER = '/* nft-fonts:start (written by nebula:nft:skin-fonts:download) */';

    public const END_MARKER = '/* nft-fonts:end */';

    private const FONT_DIR = 'view/frontend/web/fonts';

    public function __construct(
        private readonly FontsProviderFactory $providerFactory,
        private readonly File $file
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
        $families = $this->families($fonts);
        if ($families === []) {
            return ['files' => [], 'skipped' => [], 'warnings' => []];
        }

        $result = $this->providerFactory->create($moduleDir . '/' . self::FONT_DIR)
            ->generate($families, new Options(urlBase: '../fonts', force: $force));

        $output = ['files' => [], 'skipped' => [], 'warnings' => $result->warnings];
        foreach ($result->downloads as $download) {
            if ($download->status === DownloadStatus::Failed) {
                throw new \RuntimeException(sprintf('Could not download %s: %s', $download->url, (string) $download->error));
            }
            $key = $download->status === DownloadStatus::Downloaded ? 'files' : 'skipped';
            $output[$key][] = self::FONT_DIR . '/' . $download->file;
        }

        $groups = $this->byName($result->families);
        foreach ($groups as $name => $group) {
            if (array_merge(...array_map(static fn (ResolvedFamily $family): array => $family->faces, $group)) === []) {
                throw new \RuntimeException(sprintf("No font file of %s could be resolved.\n%s", $name, implode("\n", $result->warnings)));
            }
        }

        $this->writeRules($moduleDir . '/view/frontend/web/css/module.css', $this->rules($groups));

        return $output;
    }

    /**
     * The library families of a skin: one per distinct download of a family, so each role keeps its
     * own weight and style cross product. The first role of a family that asks for a fallback face
     * carries it.
     *
     * @param array<string,mixed> $fonts
     * @return list<array<string,mixed>>
     */
    private function families(array $fonts): array
    {
        $families = [];
        $withFallback = [];
        foreach ($fonts['roles'] ?? [] as $role => $font) {
            $download = $font['download'] ?? null;
            if ($download === null) {
                continue;
            }

            $spec = [
                'weights' => array_values(array_unique(array_map('intval', $download['weights']))),
                'styles' => array_values(array_unique($download['styles'])),
                'subsets' => array_values(array_unique($download['subsets'])),
            ];
            $key = $font['family'] . "\0" . json_encode($spec);
            $fallback = !empty($download['fallback']) && !isset($withFallback[$font['family']]);
            if ($fallback) {
                $withFallback[$font['family']] = true;
            }

            if (isset($families[$key])) {
                if ($fallback) {
                    $families[$key]['adjustFallback'] = true;
                    $families[$key]['fallbacks'] = $font['fallbacks'] ?? [];
                }
                continue;
            }

            $families[$key] = [
                'name' => $font['family'],
                'provider' => (string) $download['provider'],
                'cssVariable' => '--nft-font-' . $role,
                'display' => 'swap',
                'fallbacks' => $font['fallbacks'] ?? [],
                'adjustFallback' => $fallback,
            ] + $spec;
        }

        return array_values($families);
    }

    /**
     * @param ResolvedFamily[] $families
     * @return array<string,ResolvedFamily[]> by family name, in declaration order
     */
    private function byName(array $families): array
    {
        $groups = [];
        foreach ($families as $family) {
            $groups[$family->font->name][] = $family;
        }

        return $groups;
    }

    /**
     * Every face of a family once, ordered by subset, weight and style, then its fallback face.
     *
     * @param array<string,ResolvedFamily[]> $groups
     * @return string[]
     */
    private function rules(array $groups): array
    {
        $rules = [];
        foreach ($groups as $name => $group) {
            $faces = [];
            $fallback = null;
            foreach ($group as $family) {
                foreach ($family->faces as $face) {
                    $faces[sprintf('%s-%s-%s', $face->subset, $face->weight, $face->style)] = $face;
                }
                $fallback ??= $family->fallbackFace;
            }
            ksort($faces);

            foreach ($faces as $face) {
                $rules[] = CssRenderer::renderFontFace($face->with([
                    'family' => $name,
                    'display' => 'swap',
                    'files' => array_map(static fn (string $file): string => '../fonts/' . $file, $face->files),
                ]));
            }
            if ($fallback !== null) {
                $rules[] = CssRenderer::renderFallbackFace($fallback);
            }
        }

        return $rules;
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
