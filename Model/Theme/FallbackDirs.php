<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Theme;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Nebula\NftCore\Model\ActiveTheme;

/**
 * The theme source directories a "from the theme" file lookup falls back through (T-06).
 *
 * Ordered most specific first — the configured storefront theme, then its parents — with the NFT
 * theme guaranteed last. The guarantee is what keeps every consumer's old behaviour as the floor:
 * on a stock install the chain IS the NFT theme, off the storefront (no usable configured theme)
 * the chain is empty and only the NFT entry remains, and in both cases a consumer that used to
 * resolve the hardcoded theme path resolves exactly the same directory. Only a child-theme
 * install sees anything new: its own directory, searched first.
 *
 * Directories, not theme paths: a chain entry that is not on disk (a virtual theme customised in
 * admin, a theme row whose files were removed) contributes nothing rather than a null a consumer
 * would have to skip. The chain itself comes from ActiveTheme — the stack's one parent walk —
 * never from a second traversal that could disagree with it.
 */
class FallbackDirs
{
    /** @var list<string>|null */
    private ?array $dirs = null;

    public function __construct(
        private readonly ActiveTheme $activeTheme,
        private readonly ComponentRegistrarInterface $registrar,
        private readonly File $file,
    ) {
    }

    /**
     * Absolute theme directories, most specific first, NFT last, deduplicated.
     *
     * @return list<string>
     */
    public function dirs(): array
    {
        if ($this->dirs !== null) {
            return $this->dirs;
        }

        $paths = $this->activeTheme->chainPaths();
        if (!in_array(ActiveTheme::NFT, $paths, true)) {
            $paths[] = ActiveTheme::NFT;
        }

        $dirs = [];
        foreach ($paths as $path) {
            $dir = $this->registrar->getPath(ComponentRegistrar::THEME, $path);
            if (is_string($dir) && $dir !== '' && !in_array($dir, $dirs, true)) {
                $dirs[] = $dir;
            }
        }

        return $this->dirs = $dirs;
    }

    /**
     * The first directory in the fallback order that contains $relative, or null when none does.
     * The check is plain file existence; a consumer needing directory-ness checks its own result.
     */
    public function firstWith(string $relative): ?string
    {
        foreach ($this->dirs() as $dir) {
            try {
                if ($this->file->isExists($dir . '/' . $relative)) {
                    return $dir;
                }
            } catch (\Throwable) {
                // An unreadable candidate is a candidate without the file; the next one may have it.
            }
        }

        return null;
    }

    /**
     * A stable fingerprint of the fallback order, for cache ids: two stores resolving through
     * different chains must never read each other's cached discovery back.
     */
    public function fingerprint(): string
    {
        return sha1(implode("\n", $this->dirs()));
    }
}
