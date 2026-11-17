<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Test\Unit\Support\TierRendering;
use PHPUnit\Framework\TestCase;

/**
 * The product page jump bar on both tiers: Free keeps the tabs details, Pro offers the jump
 * variants and renders the bar from its own template (Siteation/nebula-frontend#1295).
 */
final class JumpBarTierRenderTest extends TestCase
{
    use TierRendering;

    private const JUMP = ['nebula_nft/components/pdp_details_variant' => 'jump'];

    public function testAStoredJumpVariantResolvesPerTier(): void
    {
        $variant = $this->tierThemeConfig(self::JUMP)->pdpDetailsVariant();

        $this->assertSame($this->tierExpect('tabs', 'jump'), $variant);
    }

    public function testTheJumpVariantsAreNotInTheThemeManifests(): void
    {
        $keys = $this->tierVariantRegistry()->keys('pdp-details');

        $this->assertContains('tabs', $keys);
        $this->assertSame(self::isProTier(), in_array('jump', $keys, true));
        $this->assertSame(self::isProTier(), in_array('jump-tabs', $keys, true));
    }

    public function testProRendersALinkPerSectionThatRenders(): void
    {
        if (!self::isProTier()) {
            $this->markTestSkipped('The jump bar template ships with Nebula_NftPro.');
        }

        $themeConfig = $this->tierThemeConfig(self::JUMP);
        $html = $this->renderTemplate($themeConfig->variantTemplate('pdp-details', 'jump'), [
            'theme_config' => $themeConfig,
            'variant' => 'jump',
            'has_description' => true,
            'has_more_info' => true,
            'band_html' => '',
            'reviews_list_html' => '<section id="reviews"></section>',
            'review_form_html' => '',
            'related_block' => null,
        ]);

        $this->assertStringContainsString('class="c-jump-nav"', $html);
        $this->assertStringContainsString('href="#pdp-section-details"', $html);
        $this->assertStringContainsString('href="#pdp-section-more"', $html);
        $this->assertStringContainsString('href="#reviews"', $html);
        $this->assertStringNotContainsString('href="#pdp-section-band"', $html);
    }

    public function testProRendersNoBarForASingleSection(): void
    {
        if (!self::isProTier()) {
            $this->markTestSkipped('The jump bar template ships with Nebula_NftPro.');
        }

        $themeConfig = $this->tierThemeConfig(self::JUMP);
        $html = $this->renderTemplate($themeConfig->variantTemplate('pdp-details', 'jump'), [
            'theme_config' => $themeConfig,
            'variant' => 'jump',
            'has_description' => true,
        ]);

        $this->assertStringNotContainsString('c-jump-nav', $html);
    }
}
