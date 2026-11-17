<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Test\Unit\Support\TierRendering;
use Nebula\NftCore\ViewModel\Icons;
use Nebula\NftCore\ViewModel\ThemeConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The header dispatcher on both tiers, and the example for TierRendering: classic is the Free
 * default, so it must render whether or not Nebula_NftPro is installed.
 */
final class HeaderTierRenderTest extends TestCase
{
    use TierRendering;

    private const DISPATCHER = 'Magento_Theme::partials/header-dispatcher.phtml';

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function classicConfigs(): array
    {
        return [
            'nothing stored' => [[]],
            'classic stored' => [['nebula_nft/components/header_variant' => 'classic']],
            'unknown key stored' => [['nebula_nft/components/header_variant' => 'retired']],
        ];
    }

    /**
     * @param array<string, string> $config
     */
    #[DataProvider('classicConfigs')]
    public function testRendersTheClassicHeader(array $config): void
    {
        $html = $this->renderHeader($this->tierThemeConfig($config));

        $this->assertStringContainsString('header-classic', $html);
        $this->assertStringContainsString('<!-- partial:Magento_Theme::partials/logo.phtml -->', $html);
        $this->assertStringContainsString('<nav>menu</nav>', $html);
    }

    /**
     * Render the dispatcher, the chosen variant inside it, and the variant's partials as markers.
     *
     * @param ThemeConfig $themeConfig
     * @return string
     */
    private function renderHeader(ThemeConfig $themeConfig): string
    {
        return $this->renderTemplate(self::DISPATCHER, [
            'theme_config' => $themeConfig,
            'icons' => $this->createStub(Icons::class),
            'logo' => null,
            'child_html' => ['navigation' => '<nav>menu</nav>'],
        ]);
    }
}
