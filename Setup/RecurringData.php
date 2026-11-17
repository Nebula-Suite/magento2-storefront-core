<?php

declare(strict_types=1);

namespace Nebula\NftCore\Setup;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Setup\InstallDataInterface;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;

/**
 * Claims the storefront for the Nebula NFT theme once, so a fresh install does not
 * require enabling it manually in the admin Design Configuration.
 *
 * This has to be a recurring data script rather than a data patch. Themes are registered
 * by Magento_Theme's own recurring data script, which runs after every module's data
 * patches, so a patch here can only ever look up a theme row that does not exist yet on a
 * store where the theme was not present during the original `setup:install`. That is every
 * store that reached this package through `composer require`. A patch is recorded as
 * applied regardless, so it can never self-correct. Recurring scripts run in module
 * sequence order and this module sequences after Magento_Theme, so by the time we are
 * called the theme is registered.
 *
 * Running on every `setup:upgrade` is what makes the repair possible, and it is also a new
 * hazard: a merchant who deliberately moves back to Luma would have the storefront taken
 * again on the next upgrade. So the claim is attempted exactly once per install and the
 * attempt is recorded in `nebula_nft/setup/default_theme_claimed`. Delete that row to
 * offer the storefront again.
 *
 * The claim itself is unchanged: it only ever takes an UNCLAIMED storefront. This package
 * is installable onto a store that already has a theme, and silently replacing it would be
 * a genuinely surprising side effect of installing a module. So the write happens when
 * nothing is configured or when the configured theme is one of Magento's stock defaults; a
 * merchant's own theme, or anybody else's, is left alone.
 */
class RecurringData implements InstallDataInterface
{
    private const THEME_FULL_PATH = 'frontend/Nebula/Nft';
    private const XML_PATH_THEME_ID = 'design/theme/theme_id';
    private const XML_PATH_CLAIMED = 'nebula_nft/setup/default_theme_claimed';

    /** Stock themes we are willing to replace: a store on one of these has not chosen anything. */
    private const REPLACEABLE = [
        'frontend/Magento/blank',
        'frontend/Magento/luma',
    ];

    public function __construct(
        private readonly ThemeProviderInterface $themeProvider,
        private readonly WriterInterface $configWriter,
        private readonly ScopeConfigInterface $scopeConfig,
    ) {
    }

    /**
     * @inheritDoc
     */
    public function install(ModuleDataSetupInterface $setup, ModuleContextInterface $context): void
    {
        if ($this->claimAlreadyAttempted()) {
            return;
        }

        $theme = $this->themeProvider->getThemeByFullPath(self::THEME_FULL_PATH);

        // No theme row yet means the theme package is not installed, or registration has not
        // reached it. Neither is a decision, so leave the attempt unspent and try again.
        if (!$theme || !$theme->getId()) {
            return;
        }

        if ($this->storefrontIsUnclaimed()) {
            $this->write(self::XML_PATH_THEME_ID, (string) $theme->getId());
        }

        $this->write(self::XML_PATH_CLAIMED, '1');
    }

    /**
     * Whether this install has already had its one chance to claim the storefront.
     */
    private function claimAlreadyAttempted(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_CLAIMED,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
    }

    /**
     * Whether the default-scope storefront theme is unset or still a stock Magento theme.
     *
     * A configured id that no longer resolves to a theme counts as unclaimed: it is a dangling
     * reference, and leaving it in place renders nothing.
     */
    private function storefrontIsUnclaimed(): bool
    {
        $current = $this->scopeConfig->getValue(
            self::XML_PATH_THEME_ID,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );

        if ($current === null || $current === '') {
            return true;
        }

        // getThemeById always answers a theme object, an unloaded one when the id does not exist,
        // so a missing id is signalled by getId() rather than by null.
        $currentTheme = $this->themeProvider->getThemeById((int) $current);

        if (!$currentTheme->getId()) {
            return true;
        }

        return in_array((string) $currentTheme->getFullPath(), self::REPLACEABLE, true);
    }

    private function write(string $path, string $value): void
    {
        $this->configWriter->save(
            $path,
            $value,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
            0
        );
    }
}
