<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Theme;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Theme\Model\Theme;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory;

/**
 * Theme rows that name a directory the install does not have.
 *
 * A theme row carrying a `theme_path` is claiming a directory on disk. When that directory is not
 * registered, every template lookup under that theme throws
 * `Required parameter 'theme_dir' was not passed` from the view fallback, and nothing in that
 * sentence says the theme's files are not installed (nebula-frontend#190).
 *
 * A virtual theme Magento creates itself is not listed: `createVirtualTheme()` leaves `theme_path`
 * null, so it claims no directory. That does not make it usable. Its static files are served under
 * `_theme<id>`, which the static resource handler rejects, so the storefront renders unstyled
 * (measured on 2.4.9, nebula-frontend#1380). NFT skins are not virtual themes. The shape listed here
 * is a row with a path and no files, which Magento manufactures itself:
 * `Theme\Registration::checkPhysicalThemes()` takes a PHYSICAL theme whose files have vanished and
 * flips its type to virtual, touching nothing else, so the path stays behind.
 *
 * The reason that is worth a check rather than a docs line is how it arises: restoring a database
 * onto an install that does not carry the theme's files. That is the sample-data path, the
 * dump-into-a-fresh-install path and the hand-a-client-a-copy path, all three of which end with a
 * demoted row and a merchant who finds out by activating it.
 */
class UninstalledThemes
{
    public function __construct(
        private readonly CollectionFactory $themeCollectionFactory,
        private readonly ComponentRegistrarInterface $componentRegistrar,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Every theme row whose claimed directory is absent, with the scopes that have it selected.
     *
     * `assignedTo` is what separates a latent row from a live outage. A demoted theme nobody
     * selected costs nothing; the same row selected at any scope is a storefront that throws.
     *
     * @return list<array{id: int, type: string, path: string, title: string, assignedTo: list<string>}>
     */
    public function find(): array
    {
        $assignments = $this->assignments();

        $found = [];
        foreach ($this->themeCollectionFactory->create() as $theme) {
            $fullPath = (string) $theme->getFullPath();
            if ($fullPath === '' || $this->componentRegistrar->getPath(ComponentRegistrar::THEME, $fullPath) !== null) {
                continue;
            }

            $id = (int) $theme->getId();
            $found[] = [
                'id' => $id,
                'type' => $this->typeName($theme),
                'path' => $fullPath,
                'title' => (string) $theme->getData('theme_title'),
                'assignedTo' => $assignments[$id] ?? [],
            ];
        }

        return $found;
    }

    /**
     * theme id => scope labels that select it.
     *
     * Read at default scope and once per store, because a theme selected for one store view is a
     * broken storefront even when the default is fine, and that is the harder case to notice.
     *
     * @return array<int, list<string>>
     */
    private function assignments(): array
    {
        $assignments = [];

        $default = (int) $this->scopeConfig->getValue(DesignInterface::XML_PATH_THEME_ID);
        if ($default !== 0) {
            $assignments[$default][] = 'default';
        }

        foreach ($this->storeManager->getStores() as $store) {
            $themeId = (int) $this->scopeConfig->getValue(
                DesignInterface::XML_PATH_THEME_ID,
                ScopeInterface::SCOPE_STORE,
                $store->getCode()
            );
            if ($themeId !== 0) {
                $assignments[$themeId][] = 'store ' . $store->getCode();
            }
        }

        return $assignments;
    }

    /**
     * `type` and `theme_title` are magic accessors on the theme model rather than methods on
     * ThemeInterface, so they are read through getData here and for the title above.
     *
     * Not a workaround to be tidied away: they exist only as `@method` annotations, the interface
     * cannot promise them, and a magic method cannot be stubbed. Rewriting these as `getType()`
     * and `getThemeTitle()` compiles, reads better and fails every test in UninstalledThemesTest.
     */
    private function typeName(Theme $theme): string
    {
        return match ((int) $theme->getData('type')) {
            ThemeInterface::TYPE_PHYSICAL => 'physical',
            ThemeInterface::TYPE_VIRTUAL => 'virtual',
            ThemeInterface::TYPE_STAGING => 'staging',
            default => 'unknown',
        };
    }
}
