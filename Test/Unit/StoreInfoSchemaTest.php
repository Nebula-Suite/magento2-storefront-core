<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager as ModuleManager;
use Nebula\NftCore\ViewModel\StoreInfoSchema;
use PHPUnit\Framework\TestCase;

/**
 * StoreInfo's Store node prints only when its setting is on and Nebula SEO prints no Organization,
 * so a page never carries two businesses.
 */
class StoreInfoSchemaTest extends TestCase
{
    public function testOffSettingPrintsNothing(): void
    {
        self::assertFalse($this->schema([], false)->shouldRender());
    }

    public function testOnWithoutNebulaSeoPrints(): void
    {
        self::assertTrue($this->schema(['siteation_storeinfo/schema_data/enabled'], false)->shouldRender());
    }

    public function testNebulaSeoOrganizationWins(): void
    {
        $flags = ['siteation_storeinfo/schema_data/enabled', 'nebula_richsnippets/general/enabled', 'nebula_richsnippets/organization/enabled'];

        self::assertFalse($this->schema($flags, true)->shouldRender());
    }

    public function testNebulaSeoWithItsOrganizationOffLeavesStoreInfoOn(): void
    {
        $flags = ['siteation_storeinfo/schema_data/enabled', 'nebula_richsnippets/general/enabled'];

        self::assertTrue($this->schema($flags, true)->shouldRender());
    }

    /**
     * @param list<string> $on Config flags that are set
     * @param bool $seoEnabled Whether Nebula_Seo is enabled
     * @return StoreInfoSchema
     */
    private function schema(array $on, bool $seoEnabled): StoreInfoSchema
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(static fn (string $path): bool => in_array($path, $on, true));
        $modules = $this->createStub(ModuleManager::class);
        $modules->method('isEnabled')->willReturn($seoEnabled);

        return new StoreInfoSchema($config, $modules);
    }
}
