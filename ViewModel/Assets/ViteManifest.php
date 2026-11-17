<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel\Assets;

use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;
use Nebula\NftCore\Model\Theme\FallbackDirs;

/**
 * Resolves a logical Vite entry (e.g. "ts/core.ts") to its content-hashed,
 * theme-relative asset path (e.g. "dist/nft-core.a1b2c3d4.js") by reading Vite's
 * build manifest. Templates pass the result to getViewFileUrl() to build the
 * Magento static URL.
 *
 * Because filenames are content-hashed, a rebuilt bundle is a NEW url, so the
 * browser never serves a stale bundle — this replaces the fragile
 * `static/version<N>` workaround (see HANDOVER.md) with proper cache-busting.
 *
 * The manifest is read once per request, from the FIRST theme in the active fallback chain that
 * ships one (T-06). A child theme with its own `web/dist` therefore serves its own hashes, and a
 * child that ships nothing reads the parent's manifest — whose files Magento's static fallback
 * already materialises under the child's asset path, so the URLs the templates build stay
 * child-relative and correct either way. A missing/invalid manifest degrades to null lookups
 * (and a warning) rather than throwing, so a not-yet-built theme never fatals a page.
 */
class ViteManifest implements ArgumentInterface
{
    /** Vite outDir, relative to the theme's web/ root. */
    private const OUT_DIR = 'dist';

    /** Vite manifest, relative to the theme root. */
    private const MANIFEST_PATH = 'web/dist/.vite/manifest.json';

    /** @var array<string,array<string,mixed>>|null entry => manifest record */
    private ?array $manifest = null;

    public function __construct(
        private readonly FallbackDirs $themeDirs,
        private readonly File $file,
        private readonly Json $json,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Theme-relative built path for a Vite entry — e.g. "ts/core.ts" =>
     * "dist/nft-core.a1b2c3d4.js" — or null when unknown. Pass the result to a
     * block's getViewFileUrl() (or the page's, in root.phtml) to get the URL.
     */
    public function assetPath(string $entry): ?string
    {
        $file = $this->load()[$entry]['file'] ?? null;

        return is_string($file) ? self::OUT_DIR . '/' . $file : null;
    }

    /**
     * Theme-relative paths of the stylesheet(s) a Vite entry pulls in (its `css`
     * array in the manifest).
     *
     * @return string[]
     */
    public function cssPaths(string $entry): array
    {
        $css = $this->load()[$entry]['css'] ?? [];
        if (!is_array($css)) {
            return [];
        }

        return array_map(fn (string $f): string => self::OUT_DIR . '/' . $f, $css);
    }

    /**
     * Decode + cache the manifest. Returns an empty map (and logs) when the
     * manifest is missing or invalid, so lookups return null instead of throwing.
     *
     * @return array<string,array<string,mixed>>
     */
    private function load(): array
    {
        if ($this->manifest !== null) {
            return $this->manifest;
        }

        $themePath = $this->themeDirs->firstWith(self::MANIFEST_PATH);
        $path = $themePath !== null ? $themePath . '/' . self::MANIFEST_PATH : null;

        if ($path === null || !$this->file->isExists($path)) {
            $this->logger->warning(
                'NFT Vite manifest not found; run `npm run build` in the theme web/ dir.',
                ['path' => $path]
            );

            return $this->manifest = [];
        }

        try {
            $decoded = $this->json->unserialize($this->file->fileGetContents($path));
        } catch (\Throwable $e) {
            $this->logger->warning('NFT Vite manifest is not valid JSON.', ['path' => $path, 'exception' => $e]);

            return $this->manifest = [];
        }

        return $this->manifest = is_array($decoded) ? $decoded : [];
    }
}
