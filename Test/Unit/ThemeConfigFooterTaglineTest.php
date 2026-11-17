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
 * The footer tagline. An unset or blank field must read as empty so the variants fall back to their default text.
 */
final class ThemeConfigFooterTaglineTest extends TestCase
{
    public function testReadsTheAppearanceFieldAtStoreScope(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('getValue')
            ->with('nebula_nft/appearance/footer_tagline', ScopeInterface::SCOPE_STORE)
            ->willReturn('For the first fix.');

        $this->assertSame('For the first fix.', $this->themeConfig($scopeConfig)->footerTagline());
    }

    /**
     * @param mixed $stored
     */
    #[DataProvider('emptyProvider')]
    public function testAnUnsetOrBlankFieldReadsAsEmpty(mixed $stored): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($stored);

        $this->assertSame('', $this->themeConfig($scopeConfig)->footerTagline());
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
     * @param string $stored
     * @param list<string> $expected
     */
    #[DataProvider('linesProvider')]
    public function testTheTaglineSplitsIntoLinesOnPipeOrNewline(string $stored, array $expected): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($stored);

        $this->assertSame($expected, $this->themeConfig($scopeConfig)->footerTaglineLines());
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function linesProvider(): array
    {
        return [
            'empty' => ['', []],
            'one line' => ['For the first fix.', ['For the first fix.']],
            'pipes' => ['One. | Two. | Three.', ['One.', 'Two.', 'Three.']],
            'newlines' => ["One.\r\nTwo.\nThree.", ['One.', 'Two.', 'Three.']],
            'stray separators' => ['| One. || Two. |', ['One.', 'Two.']],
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
