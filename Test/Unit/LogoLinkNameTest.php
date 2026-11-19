<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Test\Unit\Support\TierRendering;
use Nebula\NftCore\ViewModel\Logo;
use PHPUnit\Framework\TestCase;

/**
 * The home link's accessible name must contain what a sighted user reads (WCAG 2.5.3).
 */
final class LogoLinkNameTest extends TestCase
{
    use TierRendering;

    private const PARTIAL = 'Magento_Theme::partials/logo.phtml';

    public function testTextLogoLinkIsNamedByItsVisibleText(): void
    {
        $html = $this->renderLogo('', 'Brandt Supply', 'Brandt Supply');

        $this->assertStringContainsString('>Brandt Supply</span></a>', $html);
        $this->assertStringNotContainsString('aria-label', $html);
    }

    public function testImageLogoLinkIsNamedByTheStoreNameAlt(): void
    {
        $html = $this->renderLogo('/logo.svg', 'Brandt Supply', 'Brandt Supply');

        $this->assertStringContainsString('alt="Brandt&#x20;Supply"', $html);
        $this->assertStringNotContainsString('aria-label', $html);
    }

    public function testImageLogoWithoutAnyNameKeepsAFallbackLabel(): void
    {
        $html = $this->renderLogo('/logo.svg', '', '');

        $this->assertStringContainsString('aria-label="Go&#x20;to&#x20;Home&#x20;page"', $html);
    }

    public function testFooterTextLogoHasNoLabelEither(): void
    {
        $html = $this->renderLogo('', 'Brandt Supply', 'Brandt Supply', 'footer');

        $this->assertStringNotContainsString('aria-label', $html);
    }

    private function renderLogo(string $src, string $name, string $alt, string $context = 'header'): string
    {
        $logo = $this->createStub(Logo::class);
        $logo->method('src')->willReturn($src);
        $logo->method('footerSrc')->willReturn($src);
        $logo->method('darkSrc')->willReturn(null);
        $logo->method('storeName')->willReturn($name);
        $logo->method('alt')->willReturn($alt);
        $logo->method('homeUrl')->willReturn('/');
        $logo->method('headerTagline')->willReturn('');

        return $this->renderTemplate(self::PARTIAL, ['logo' => $logo, 'context' => $context]);
    }
}
