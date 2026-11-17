<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;

/**
 * Whether the storefront being served right now is running the NFT theme.
 *
 * A Magento installation can carry several store views on several themes, and a module installs
 * into all of them at once. Everything this package does to the page is NFT's business and nobody
 * else's, so anything with a store-wide reach has to ask this question first. `etc/config.xml`
 * cannot: a `<default>` block is the fallback for every store view in the installation and has no
 * theme dimension at all.
 *
 * **The answer is deliberately three-valued, and the third value is the important one.** The
 * callers act in opposite directions — one hardens the policy, one widens it back, one downgrades
 * the mode — so a plain boolean makes "I could not tell" indistinguishable from a definite answer,
 * and whichever caller reads that wrongly does the unsafe thing silently. `null` means unknown, and
 * every caller is written to do nothing at all with it.
 *
 * **It resolves the theme from configuration, not from the loaded design, and that is the fix.**
 * `getDesignTheme()` needs `Area::load('design')`, which does not happen when full-page cache
 * answers the request: PHP never renders the page. So on a **cache hit** it reported "not NFT" for
 * NFT's own storefront, and the CSP callers duly widened `script-src` back to `'unsafe-inline'
 * 'unsafe-eval'` and dropped the policy to report-only. That is the majority of page views, and it
 * was invisible because every measurement was taken straight after a cache flush, which is always a
 * miss. `getConfigurationDesignTheme()` is a scope-config read of `design/theme/theme_id`, which is
 * available whether or not anything rendered.
 *
 * The comparison walks the whole inheritance chain rather than the theme's own path, because a
 * merchant who customises NFT in admin gets a **virtual** theme whose own full path is not
 * `frontend/Nebula/Nft` and whose parent is. Comparing the theme alone would read that store as
 * somebody else's and hand it the permissive policy.
 */
class ActiveTheme
{
    public const NFT = 'frontend/Nebula/Nft';

    private ?bool $resolved = null;

    private bool $asked = false;

    /** @var list<string>|null */
    private ?array $chain = null;

    /**
     * @param string[] $themePaths theme full paths that count as NFT, including any child theme
     *                             a distribution wants treated as the same storefront
     */
    public function __construct(
        private readonly DesignInterface $design,
        private readonly ThemeProviderInterface $themeProvider,
        private readonly State $appState,
        private readonly array $themePaths = [self::NFT],
    ) {
    }

    /**
     * Whether this is a storefront request served by NFT or by a theme that inherits from it.
     *
     * @return bool|null true when it is NFT's, false when it is definitely somebody else's, and
     *                   null when the theme cannot be determined — not a storefront request, no
     *                   theme configured, or a configured id that resolves to nothing.
     */
    public function isNft(): ?bool
    {
        if (!$this->asked) {
            $this->asked = true;
            $this->resolved = $this->resolve();
        }

        return $this->resolved;
    }

    /**
     * The configured storefront theme's inheritance chain as theme full paths, most specific
     * first — `['frontend/MyVendor/nft-child', 'frontend/Nebula/Nft']` for a child install,
     * `['frontend/Nebula/Nft']` for a stock one, `[]` when no usable theme is configured.
     *
     * This is the ONE parent walk in the stack (T-06): everything that resolves a file "from the
     * theme" — the Vite manifest, the skin and variant registries, the JIT compile input — asks
     * this rather than walking parents itself, so two resolvers can never disagree about what the
     * chain is.
     *
     * Unlike isNft() this does not require the frontend area: the chain describes the CONFIGURED
     * storefront theme, which is a scope-config read that answers the same in admin and CLI, and
     * the admin-side consumers (the JIT compile input) need exactly that. Default scope only —
     * a multi-store install whose stores run different NFT children resolves the default store's
     * chain here, which is the pre-existing posture of every consumer this replaces.
     *
     * @return list<string>
     */
    public function chainPaths(): array
    {
        if ($this->chain !== null) {
            return $this->chain;
        }

        $theme = $this->configuredTheme();
        if ($theme === null) {
            return $this->chain = [];
        }

        $paths = [];
        // getInheritedThemes() answers root-first including the theme itself; most specific
        // first is the fallback order, hence the reverse. An unloaded theme answers an empty
        // chain, hence the fallback to the theme itself.
        foreach (array_reverse($theme->getInheritedThemes() ?: [$theme]) as $ancestor) {
            $path = (string) $ancestor->getFullPath();
            if ($path !== '' && !in_array($path, $paths, true)) {
                $paths[] = $path;
            }
        }

        return $this->chain = $paths;
    }

    private function resolve(): ?bool
    {
        if (!$this->isFrontend()) {
            return null;
        }

        $theme = $this->configuredTheme();

        if ($theme === null) {
            return null;
        }

        // getInheritedThemes() answers root-first and includes the theme itself. An unloaded theme
        // answers an empty chain, hence the fallback to its own path.
        foreach ($theme->getInheritedThemes() ?: [$theme] as $ancestor) {
            if (in_array((string) $ancestor->getFullPath(), $this->themePaths, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The theme `design/theme/theme_id` names for this store, or null when it names nothing usable.
     */
    private function configuredTheme(): ?ThemeInterface
    {
        try {
            $configured = (string) $this->design->getConfigurationDesignTheme(Area::AREA_FRONTEND);
        } catch (\Throwable) {
            return null;
        }

        if ($configured === '') {
            return null;
        }

        // The setting holds an id on every store that went through Design Configuration, and a full
        // path on one configured from a file. Both spellings are valid and both reach here.
        $theme = ctype_digit($configured)
            ? $this->themeProvider->getThemeById((int) $configured)
            : $this->themeProvider->getThemeByFullPath($configured);

        // getThemeById answers an unloaded theme rather than null when the id does not exist, so a
        // dangling reference is signalled by getId(). It renders nothing, and it is certainly not a
        // reason to decide the storefront belongs to somebody else.
        return $theme->getId() ? $theme : null;
    }

    private function isFrontend(): bool
    {
        try {
            return $this->appState->getAreaCode() === Area::AREA_FRONTEND;
        } catch (\Throwable) {
            return false;
        }
    }
}
