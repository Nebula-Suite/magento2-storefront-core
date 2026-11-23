<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\Config\Source\HeaderSearchLayout;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use Nebula\NftCore\ViewModel\ThemeConfig;

/**
 * Inline Header Search defaults to off: existing shops keep the search behind the icon. The
 * placeholder and the submit button are opt-in too.
 */
final class ThemeConfigHeaderSearchTest extends TestCase
{
    public function testReadsTheFlagAtStoreScope(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('nebula_nft/components/header_search_inline', ScopeInterface::SCOPE_STORE)
            ->willReturn(true);

        $this->assertTrue($this->themeConfig($scopeConfig)->headerSearchInline());
    }

    public function testIsOffWhenUnset(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn(false);

        $this->assertFalse($this->themeConfig($scopeConfig)->headerSearchInline());
    }

    public function testPlaceholderIsTrimmedAndEmptyWhenUnset(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            ['nebula_nft/components/header_search_placeholder', ScopeInterface::SCOPE_STORE, null, '  Search tools  '],
        ]);

        $this->assertSame('Search tools', $this->themeConfig($scopeConfig)->headerSearchPlaceholder());
        $this->assertSame('', $this->themeConfig($this->createStub(ScopeConfigInterface::class))->headerSearchPlaceholder());
    }

    public function testButtonReadsItsFlagAtStoreScope(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('nebula_nft/components/header_search_button', ScopeInterface::SCOPE_STORE)
            ->willReturn(true);

        $this->assertTrue($this->themeConfig($scopeConfig)->headerSearchButton());
    }

    public function testLayoutDefaultsToSheetAndAcceptsPanel(): void
    {
        $this->assertSame('sheet', $this->layoutFor('sheet'));
        $this->assertSame('panel', $this->layoutFor('panel'));
        $this->assertSame('sheet', $this->themeConfig($this->createStub(ScopeConfigInterface::class))->headerSearchLayout());
    }

    public function testRetiredTakeoverAndUnknownValuesReadAsTheSheet(): void
    {
        $this->assertSame('sheet', $this->layoutFor('takeover'));
        $this->assertSame('sheet', $this->layoutFor('anything'));
    }

    public function testSourceOffersExactlyTheTwoDesignedLayouts(): void
    {
        $options = (new HeaderSearchLayout())->toOptionArray();

        $this->assertSame(['sheet', 'panel'], array_column($options, 'value'));
        $this->assertSame(
            ['Compact sheet under the icon', 'Header wide panel'],
            array_map(static fn (array $option): string => (string) $option['label'], $options)
        );
    }

    /**
     * @param string $stored
     * @return string
     */
    private function layoutFor(string $stored): string
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            ['nebula_nft/components/header_search_layout', ScopeInterface::SCOPE_STORE, null, $stored],
        ]);

        return $this->themeConfig($scopeConfig)->headerSearchLayout();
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
