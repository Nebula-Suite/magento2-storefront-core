<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\NftCore\Setup\Patch\Data\MigrateConfigSectionToNebula;
use Nebula\NftCore\Setup\Patch\Data\MigrateHeaderSearchLayoutValues;
use PHPUnit\Framework\TestCase;

/**
 * A stored layout the source no longer offers (the retired takeover) lands on the header wide
 * panel, so the admin select and the storefront agree.
 */
final class MigrateHeaderSearchLayoutValuesTest extends TestCase
{
    public function testRewritesEveryValueOutsideTheTwoLayoutsOntoThePanel(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())
            ->method('update')
            ->with(
                'core_config_data',
                ['value' => 'panel'],
                [
                    'path = ?' => 'nebula_nft/components/header_search_layout',
                    'value NOT IN (?)' => ['sheet', 'panel'],
                ]
            )
            ->willReturn(1);

        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);
        $setup->method('getTable')->willReturnArgument(0);

        (new MigrateHeaderSearchLayoutValues($setup))->apply();
    }

    public function testRunsAfterTheSectionRename(): void
    {
        $this->assertSame(
            [MigrateConfigSectionToNebula::class],
            MigrateHeaderSearchLayoutValues::getDependencies()
        );
    }
}
