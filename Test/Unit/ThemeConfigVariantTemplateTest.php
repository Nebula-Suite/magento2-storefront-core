<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use Nebula\NftCore\ViewModel\ThemeConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The header, menu and footer dispatchers render the template the variant manifest names, so a child
 * theme can alias a variant to a template it does not ship under the key's own name.
 */
final class ThemeConfigVariantTemplateTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function slotProvider(): array
    {
        return ['header' => ['header'], 'menu' => ['menu'], 'footer' => ['footer']];
    }

    #[DataProvider('slotProvider')]
    public function testTheManifestTemplateWins(string $type): void
    {
        $template = 'Magento_Theme::variants/' . $type . '/clean.phtml';

        $this->assertSame($template, $this->themeConfig(['template' => $template])->variantTemplate($type, 'alias'));
    }

    #[DataProvider('slotProvider')]
    public function testAMissingOrBlankTemplateFallsBackToTheConvention(string $type): void
    {
        $expected = 'Magento_Theme::variants/' . $type . '/alias.phtml';

        $this->assertSame($expected, $this->themeConfig(['label' => 'Alias'])->variantTemplate($type, 'alias'));
        $this->assertSame($expected, $this->themeConfig(['template' => ''])->variantTemplate($type, 'alias'));
        $this->assertSame($expected, $this->themeConfig(null)->variantTemplate($type, 'alias'));
    }

    public function testTheChildFixtureHeaderAliasesTheParentTemplate(): void
    {
        $manifest = json_decode(
            (string) file_get_contents(
                dirname(__DIR__, 3) . '/magento2-theme-frontend-nft-child/Magento_Theme/templates/variants/header/child-fixture.json'
            ),
            true
        );

        $this->assertSame(
            'Magento_Theme::variants/header/compact.phtml',
            $this->themeConfig($manifest)->variantTemplate('header', 'child-fixture')
        );
    }

    /**
     * @param array<string,mixed>|null $manifest
     */
    private function themeConfig(?array $manifest): ThemeConfig
    {
        $registry = $this->createStub(VariantRegistry::class);
        $registry->method('get')->willReturn($manifest);

        return new ThemeConfig(
            $this->createStub(ScopeConfigInterface::class),
            $registry,
            $this->createStub(SkinRegistry::class)
        );
    }
}
