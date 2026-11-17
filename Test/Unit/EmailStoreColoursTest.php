<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Email\Model\Template\Filter;
use Magento\Framework\View\Design\ThemeInterface;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Plugin\Email\StoreColours;
use Nebula\NftCore\ViewModel\ThemeConfig;
use Nebula\NftCore\ViewModel\ThemeConfigFactory;

/**
 * The email stylesheet is compiled once per theme, while the skin and brand colours are per store,
 * so the plugin appends the active store's colours to the compiled CSS. Mail clients cannot use
 * custom properties or newer colour functions, so only plain colours may reach the mail.
 */
class EmailStoreColoursTest extends TestCase
{
    private const BASE = '.wrapper{background-color:#ffffff;}';

    public function testBrandPrimaryReachesTheButton(): void
    {
        $css = $this->filtered('--color-primary:#0c640d;--color-on-primary:#ffffff');

        $this->assertStringStartsWith(self::BASE, $css);
        $this->assertStringContainsString('.button a, a.button{background-color:#0c640d;color:#ffffff;}', $css);
    }

    public function testTheLightHalfOfALightDarkPairIsUsed(): void
    {
        $css = $this->filtered('--color-primary:light-dark(#4f46e5, #7a74f2);--color-fg:light-dark(#101010, #f0f0f0)');

        $this->assertStringContainsString('background-color:#4f46e5;', $css);
        $this->assertStringContainsString('color:#101010;', $css);
        $this->assertStringNotContainsString('#7a74f2', $css);
    }

    public function testColourFunctionsMailClientsCannotReadAreLeftToTheDefaults(): void
    {
        $css = $this->filtered('--color-primary:oklch(0.5 0.2 270);--color-muted:color-mix(in oklab, red, blue);--color-border:var(--x)');

        $this->assertSame(self::BASE, $css);
    }

    public function testNoStoreColoursLeavesTheStylesheetUntouched(): void
    {
        $this->assertSame(self::BASE, $this->filtered(''));
    }

    public function testAnEmptyStylesheetStaysEmpty(): void
    {
        $this->assertSame('', $this->filtered('--color-primary:#0c640d', css: ''));
    }

    public function testAnotherThemeKeepsItsOwnMail(): void
    {
        $this->assertSame(self::BASE, $this->filtered('--color-primary:#0c640d', theme: 'frontend/Vendor/Other'));
    }

    public function testAChildOfNftInheritsTheColours(): void
    {
        $css = $this->filtered('--color-primary:#0c640d', theme: 'frontend/Shop/Child', parent: 'frontend/Nebula/Nft');

        $this->assertStringContainsString('background-color:#0c640d;', $css);
    }

    public function testTheEmptyStylesheetCommentIsDropped(): void
    {
        $this->assertSame('', $this->directive('/* Contents of the specified CSS file could not be loaded or is empty */'));
        $this->assertSame('', $this->directive("/*\nCompilation from source: LESS file is empty: css/email.less\n*/"));
    }

    public function testRealCssFromTheDirectiveIsKept(): void
    {
        $this->assertSame('.a{color:red;} /* x */', $this->directive('.a{color:red;} /* x */'));
    }

    public function testAnotherThemeKeepsTheEmptyStylesheetComment(): void
    {
        $comment = '/* empty */';

        $this->assertSame($comment, $this->directive($comment, 'frontend/Vendor/Other'));
    }

    private function directive(string $result, string $theme = 'frontend/Nebula/Nft'): string
    {
        $own = $this->createStub(ThemeInterface::class);
        $own->method('getFullPath')->willReturn($theme);
        $own->method('getInheritedThemes')->willReturn([$own]);
        $filter = $this->createStub(Filter::class);
        $filter->method('getDesignParams')->willReturn(['themeModel' => $own]);

        return (new StoreColours($this->createStub(ThemeConfigFactory::class)))->afterCssDirective($filter, $result);
    }

    private function filtered(
        string $declarations,
        string $css = self::BASE,
        string $theme = 'frontend/Nebula/Nft',
        ?string $parent = null
    ): string {
        $themeConfig = $this->createStub(ThemeConfig::class);
        $themeConfig->method('cssVarDeclarations')->willReturn($declarations);
        $factory = $this->createStub(ThemeConfigFactory::class);
        $factory->method('create')->willReturn($themeConfig);

        $own = $this->createStub(ThemeInterface::class);
        $own->method('getFullPath')->willReturn($theme);
        $chain = [$own];
        if ($parent !== null) {
            $root = $this->createStub(ThemeInterface::class);
            $root->method('getFullPath')->willReturn($parent);
            array_unshift($chain, $root);
        }
        $own->method('getInheritedThemes')->willReturn($chain);

        $filter = $this->createStub(Filter::class);
        $filter->method('getDesignParams')->willReturn(['themeModel' => $own]);

        return (new StoreColours($factory))->afterGetCssFilesContent($filter, $css, ['css/email-inline.css']);
    }
}
