<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Test\Unit\Support\TierRendering;
use Nebula\NftCore\ViewModel\Icons;
use Nebula\NftCore\ViewModel\ThemeConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The menu dispatcher on both tiers: inline is the Free default, and the left, shop, megamenu and
 * departments variants ship with Nebula_NftPro (Siteation/nebula-frontend#1292).
 */
final class MenuTierRenderTest extends TestCase
{
    use TierRendering;

    private const DISPATCHER = 'Magento_Theme::partials/menu-dispatcher.phtml';
    private const BAR = '<!-- partial:Magento_Theme::partials/menu-bar.phtml -->';
    private const DIRECTORY = '<!-- partial:Nebula_NftPro::partials/menu-directory.phtml -->';

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function inlineConfigs(): array
    {
        return [
            'nothing stored' => [[]],
            'inline stored' => [['nebula_nft/components/menu_variant' => 'inline']],
            'unknown key stored' => [['nebula_nft/components/menu_variant' => 'retired']],
        ];
    }

    /**
     * @param array<string, string> $config
     */
    #[DataProvider('inlineConfigs')]
    public function testRendersTheInlineMenu(array $config): void
    {
        $themeConfig = $this->tierThemeConfig($config);

        $this->assertSame('inline', $themeConfig->menuVariant());
        $this->assertStringContainsString(self::BAR, $this->renderMenu($themeConfig));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function panelVariants(): array
    {
        return [
            'shop' => ['shop'],
            'megamenu' => ['megamenu'],
            'departments' => ['departments'],
        ];
    }

    #[DataProvider('panelVariants')]
    public function testPanelVariantsRenderOnProAndFallBackToInlineOnFree(string $key): void
    {
        $themeConfig = $this->tierThemeConfig(['nebula_nft/components/menu_variant' => $key]);
        $html = $this->renderMenu($themeConfig);

        $this->assertSame($this->tierExpect('inline', $key), $themeConfig->menuVariant());
        $this->assertStringContainsString($this->tierExpect(self::BAR, self::DIRECTORY), $html);
        $this->assertStringNotContainsString($this->tierExpect(self::DIRECTORY, self::BAR), $html);
    }

    public function testLeftIsProOnly(): void
    {
        $themeConfig = $this->tierThemeConfig(['nebula_nft/components/menu_variant' => 'left']);

        $this->assertSame($this->tierExpect('inline', 'left'), $themeConfig->menuVariant());
        $this->assertSame(
            $this->tierExpect('Magento_Theme::variants/menu/inline.phtml', 'Nebula_NftPro::variants/menu/left.phtml'),
            $themeConfig->variantTemplate('menu', $themeConfig->menuVariant())
        );
    }

    public function testRegistryHoldsOnlyInlineOnFree(): void
    {
        $keys = $this->tierVariantRegistry()->keys('menu');

        $this->assertSame($this->tierExpect('inline', 'inline,left,megamenu,shop,departments'), implode(',', $keys));
    }

    /**
     * Render the dispatcher and the chosen variant, with the variant's partials as markers.
     *
     * @param ThemeConfig $themeConfig
     * @return string
     */
    private function renderMenu(ThemeConfig $themeConfig): string
    {
        return $this->renderTemplate(self::DISPATCHER, [
            'theme_config' => $themeConfig,
            'icons' => $this->createStub(Icons::class),
        ], 1);
    }
}
