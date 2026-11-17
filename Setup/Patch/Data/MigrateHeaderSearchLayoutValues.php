<?php

declare(strict_types=1);

namespace Nebula\NftCore\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Nebula\NftCore\ViewModel\ThemeConfig;

/**
 * Rewrite a stored Header Search Layout that is no longer an option onto the header wide panel.
 *
 * The first release of the setting offered a `takeover` layout that the approved design does not
 * include. ThemeConfig already renders any unknown value as the panel, but the admin select would
 * show its first option for a value it does not list, so the form would say one thing while the
 * storefront does another. Rewriting the row keeps both in step. Idempotent: a second run matches
 * nothing.
 */
class MigrateHeaderSearchLayoutValues implements DataPatchInterface
{
    public const PATH = 'nebula_nft/components/header_search_layout';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    /**
     * @return self
     */
    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $connection->update(
            $this->moduleDataSetup->getTable('core_config_data'),
            ['value' => ThemeConfig::SEARCH_LAYOUT_PANEL],
            [
                'path = ?' => self::PATH,
                'value NOT IN (?)' => [ThemeConfig::SEARCH_LAYOUT_SHEET, ThemeConfig::SEARCH_LAYOUT_PANEL],
            ]
        );

        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [MigrateConfigSectionToNebula::class];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }
}
