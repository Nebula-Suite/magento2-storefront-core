<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use Nebula\NftCore\ViewModel\ThemeConfig;

/**
 * The mobile departments row needs both its flag and the departments menu variant.
 */
final class ThemeConfigMobileRowTest extends TestCase
{
    public function testOnWithDepartmentsMenu(): void
    {
        $this->assertTrue($this->themeConfig('departments', true)->menuMobileRow());
    }

    public function testOffByDefault(): void
    {
        $this->assertFalse($this->themeConfig('departments', false)->menuMobileRow());
    }

    public function testIgnoredForOtherMenus(): void
    {
        $this->assertFalse($this->themeConfig('megamenu', true)->menuMobileRow());
    }

    /**
     * @param string $menu Active menu variant key.
     * @param bool $flag Value of the mobile row flag.
     * @return ThemeConfig
     */
    private function themeConfig(string $menu, bool $flag): ThemeConfig
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($menu);
        $scopeConfig->method('isSetFlag')->willReturn($flag);
        $registry = $this->createStub(VariantRegistry::class);
        $registry->method('keys')->willReturn(['megamenu', 'departments']);

        return new ThemeConfig(
            $scopeConfig,
            $registry,
            $this->createStub(SkinRegistry::class)
        );
    }
}
