<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use Nebula\NftCore\ViewModel\ThemeConfig;

/**
 * The optional footer copyright row items. Both default to absent: existing shops must not grow a
 * stray line or link in their footer.
 */
final class ThemeConfigFooterBottomTest extends TestCase
{
    public function testReadsTheCentreTextAtStoreScope(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with('nebula_nft/appearance/footer_centre_text', ScopeInterface::SCOPE_STORE)
            ->willReturn(' Made for moving. ');

        $this->assertSame('Made for moving.', $this->themeConfig($scopeConfig)->footerCentreText());
    }

    /**
     * @param mixed $stored
     */
    #[DataProvider('emptyProvider')]
    public function testAnUnsetOrBlankCentreTextReadsAsEmpty(mixed $stored): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($stored);

        $this->assertSame('', $this->themeConfig($scopeConfig)->footerCentreText());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function emptyProvider(): array
    {
        return [
            'never saved' => [null],
            'saved empty' => [''],
            'only whitespace' => ["  \n"],
        ];
    }

    public function testReadsTheFooterCopyrightAtStoreScope(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with('design/footer/copyright', ScopeInterface::SCOPE_STORE)
            ->willReturn(' © 2026 Nebula Track. ');

        $this->assertSame('© 2026 Nebula Track.', $this->themeConfig($scopeConfig)->footerCopyright());
    }

    public function testReadsTheStoreNameAtStoreScope(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with('general/store_information/name', ScopeInterface::SCOPE_STORE)
            ->willReturn(' Track ');

        $this->assertSame('Track', $this->themeConfig($scopeConfig)->storeName());
    }

    public function testAnUnsetCopyrightReadsAsEmpty(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn(null);

        $this->assertSame('', $this->themeConfig($scopeConfig)->footerCopyright());
    }

    public function testBackToTopReadsTheFlagAtStoreScope(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('nebula_nft/appearance/footer_back_to_top', ScopeInterface::SCOPE_STORE)
            ->willReturn(true);

        $this->assertTrue($this->themeConfig($scopeConfig)->footerBackToTop());
    }

    public function testBackToTopIsOffWhenUnset(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')->willReturn(false);

        $this->assertFalse($this->themeConfig($scopeConfig)->footerBackToTop());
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
