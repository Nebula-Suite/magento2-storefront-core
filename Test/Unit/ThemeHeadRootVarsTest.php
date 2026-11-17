<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\View\Element\Template\Context;
use Nebula\CspUtilities\ViewModel\InlineScript;
use Nebula\NftCore\Block\ThemeHead;
use Nebula\NftCore\ViewModel\ThemeConfig;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\Token\RootCss;

/**
 * The skin and brand-colour custom properties as the `:root{…}` rule theme-head.phtml renders
 * in a `<style>` element (#1081). They used to be a `style` attribute on `<html>`.
 *
 * The rule's content is the tag's content, so the one thing it must never do is close the tag:
 * the declarations come from skin JSON and admin config.
 */
class ThemeHeadRootVarsTest extends TestCase
{
    public function testTheDeclarationsBecomeOneRootRule(): void
    {
        $this->assertSame(
            ":root {\n\t--font-body: Inter;\n\t--color-primary: #0a0;\n}",
            $this->themeHead(['font-body' => 'Inter', 'color-primary' => '#0a0'])->rootVarsCss()
        );
    }

    /**
     * No declarations, no rule: the template then emits no `<style>` at all, rather than an empty
     * `:root{}` whose hash would still be added to the policy.
     */
    public function testNoDeclarationsGiveNoRule(): void
    {
        $this->assertSame('', $this->themeHead([])->rootVarsCss());
    }

    public function testAValueCannotCloseTheStyleTag(): void
    {
        $css = $this->themeHead(['x' => 'a</StYlE><script>alert(1)</script>'])->rootVarsCss();

        $this->assertStringNotContainsString('<', $css);
    }

    /**
     * @param array<string, string> $variables
     */
    private function themeHead(array $variables): ThemeHead
    {
        $themeConfig = $this->createStub(ThemeConfig::class);
        $themeConfig->method('rootVariables')->willReturn($variables);

        return new ThemeHead(
            $this->createStub(Context::class),
            $themeConfig,
            $this->createStub(InlineScript::class),
            new RootCss()
        );
    }
}
