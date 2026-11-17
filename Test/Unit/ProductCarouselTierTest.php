<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Test\Unit\Support\TierRendering;
use PHPUnit\Framework\TestCase;

/**
 * The Nebula Content product carousel renders with the listing card only in Pro
 * (Siteation/nebula-frontend#1297). Free ships no override, so Nebula_CmsFrontend draws its own
 * carousel, and no Free file names the Pro card block.
 */
final class ProductCarouselTierTest extends TestCase
{
    use TierRendering;

    private const PRO_CARDS = 'Nebula\NftPro\Block\Product\ProductCards';

    public function testTheThemeNoLongerOverridesTheCarouselTemplate(): void
    {
        $this->assertFileDoesNotExist(
            dirname(__DIR__, 3) . '/magento2-theme-frontend-nft/Nebula_CmsFrontend/templates/component/product-carousel.phtml'
        );
    }

    public function testTheListingCardBlockExistsOnlyInTheProTier(): void
    {
        $this->assertSame($this->tierExpect('free', 'pro'), class_exists(self::PRO_CARDS) ? 'pro' : 'free');
    }

    public function testNoFreeFileNamesTheProCardBlock(): void
    {
        $core = dirname(__DIR__, 2);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($core, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!in_array($file->getExtension(), ['php', 'phtml', 'xml'], true) || str_contains($file->getPathname(), '/Test/')) {
                continue;
            }
            $this->assertStringNotContainsString('ProductCards', (string) file_get_contents($file->getPathname()), $file->getPathname());
        }
    }
}
