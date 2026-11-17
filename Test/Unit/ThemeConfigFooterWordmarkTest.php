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
 * The optional footer wordmark. Every footer variant renders it only when this reader returns a
 * non-empty string, so an unset or whitespace-only field must read as empty: existing shops must
 * not grow an empty block in their footer.
 */
final class ThemeConfigFooterWordmarkTest extends TestCase
{
    public function testReadsTheAppearanceFieldAtStoreScope(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with('nebula_nft/appearance/footer_wordmark', ScopeInterface::SCOPE_STORE)
            ->willReturn('beautifully you.');

        $this->assertSame('beautifully you.', $this->themeConfig($scopeConfig)->footerWordmark());
    }

    /**
     * @param mixed $stored
     */
    #[DataProvider('emptyProvider')]
    public function testAnUnsetOrBlankFieldReadsAsEmpty(mixed $stored): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($stored);

        $this->assertSame('', $this->themeConfig($scopeConfig)->footerWordmark());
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
