<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use Nebula\NftCore\ViewModel\ThemeConfig;
use PHPUnit\Framework\TestCase;

/**
 * Footer templates read their class slots from the active manifest; a manifest without
 * slots, or with a malformed one, must give an empty map rather than break the footer.
 */
final class ThemeConfigFooterClassesTest extends TestCase
{
    public function testReturnsTheActiveManifestsStringSlots(): void
    {
        $manifest = ['key' => 'mega', 'classes' => ['footer' => 'border-t', 'band' => 'mx-auto', 'bad' => ['x']]];

        self::assertSame(['footer' => 'border-t', 'band' => 'mx-auto'], $this->themeConfig($manifest)->footerClasses());
    }

    public function testAManifestWithoutSlotsGivesNone(): void
    {
        self::assertSame([], $this->themeConfig(['key' => 'mega'])->footerClasses());
        self::assertSame([], $this->themeConfig(['key' => 'mega', 'classes' => 'flat'])->footerClasses());
    }

    /**
     * @param array<string, mixed> $manifest The active footer manifest
     * @return ThemeConfig
     */
    private function themeConfig(array $manifest): ThemeConfig
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('mega');
        $variants = $this->createStub(VariantRegistry::class);
        $variants->method('keys')->willReturn(['mega']);
        $variants->method('get')->willReturn($manifest);

        return new ThemeConfig(
            $scopeConfig,
            $variants,
            $this->createStub(SkinRegistry::class)
        );
    }
}
