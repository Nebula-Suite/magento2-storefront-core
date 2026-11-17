<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\Config\Source\HeaderPanelDisplay;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use Nebula\NftCore\ViewModel\ThemeConfig;

/**
 * Account and Cart Display defaults to the popover, so existing shops keep the menus under the icons.
 */
final class ThemeConfigHeaderPanelDisplayTest extends TestCase
{
    public function testDefaultsToPopoverAndAcceptsSide(): void
    {
        $this->assertSame('side', $this->displayFor('side'));
        $this->assertSame('popover', $this->displayFor('popover'));
        $this->assertSame('popover', $this->themeConfig($this->createStub(ScopeConfigInterface::class))->headerPanelDisplay());
    }

    public function testUnknownValuesReadAsThePopover(): void
    {
        $this->assertSame('popover', $this->displayFor('drawer'));
    }

    public function testSourceOffersExactlyTheTwoDisplays(): void
    {
        $options = (new HeaderPanelDisplay())->toOptionArray();

        $this->assertSame(['popover', 'side'], array_column($options, 'value'));
        $this->assertSame(
            ['Popover under the icon', 'Side panel'],
            array_map(static fn (array $option): string => (string) $option['label'], $options)
        );
    }

    /**
     * @param string $stored
     * @return string
     */
    private function displayFor(string $stored): string
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            ['nebula_nft/components/header_panel_display', ScopeInterface::SCOPE_STORE, null, $stored],
        ]);

        return $this->themeConfig($scopeConfig)->headerPanelDisplay();
    }

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @return ThemeConfig
     */
    private function themeConfig(ScopeConfigInterface $scopeConfig): ThemeConfig
    {
        return new ThemeConfig(
            $scopeConfig,
            $this->createStub(VariantRegistry::class),
            $this->createStub(SkinRegistry::class)
        );
    }
}
