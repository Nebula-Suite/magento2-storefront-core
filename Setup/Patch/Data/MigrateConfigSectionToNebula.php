<?php

declare(strict_types=1);

namespace Nebula\NftCore\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Move this module's stored configuration onto the nebula_nft section.
 *
 *   siteation_nft/<group>/<field> → nebula_nft/<group>/<field>
 *
 * The section id was renamed on 2026-09-21 with the rest of the stack's
 * identifiers. A section rename is invisible to Magento: the admin renders the
 * new section empty and every stored value keeps sitting under a path nothing
 * reads any more, so a merchant's skin, brand colours and variant choices
 * silently revert to defaults. Nothing reports this, which is why it is a patch
 * and not a release note.
 *
 * Runs before nft-core's RecurringData, because recurring scripts run after every
 * module's data patches. That ordering is what carries
 * `nebula_nft/setup/default_theme_claimed` across, so a store that already
 * declined the theme claim is not claimed a second time.
 *
 * Idempotent: it upserts each old-path row onto the new path preserving scope and
 * scope_id, then deletes the old rows. Re-running finds nothing. It works on
 * core_config_data directly rather than through ScopeConfig, which would read a
 * cache written before the rename.
 */
class MigrateConfigSectionToNebula implements DataPatchInterface
{
    private const OLD_SECTION = 'siteation_nft';
    private const NEW_SECTION = 'nebula_nft';

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');

        $rows = $connection->fetchAll(
            $connection->select()
                ->from($table)
                ->where('path LIKE ?', self::OLD_SECTION . '/%')
        );

        foreach ($rows as $row) {
            $newPath = self::NEW_SECTION . substr((string) $row['path'], strlen(self::OLD_SECTION));

            // Unique key is (scope, scope_id, path). A value already written under the
            // new path wins: it is the more recent of the two by definition.
            $connection->insertOnDuplicate(
                $table,
                [
                    'scope' => $row['scope'],
                    'scope_id' => (int) $row['scope_id'],
                    'path' => $newPath,
                    'value' => $row['value'],
                ],
                []
            );
        }

        if ($rows) {
            $connection->delete(
                $table,
                [$connection->quoteInto('path LIKE ?', self::OLD_SECTION . '/%')]
            );
        }

        return $this;
    }

    /**
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }
}
