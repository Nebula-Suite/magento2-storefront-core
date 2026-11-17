<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\ViewModel\SubcategoryNav;
use PHPUnit\Framework\TestCase;

/**
 * The subcategory nav: off unless the shop or the category asks for it, and the category wins.
 */
class SubcategoryNavTest extends TestCase
{
    public function testTheNavIsOffByDefault(): void
    {
        $config = simplexml_load_file(dirname(__DIR__, 2) . '/etc/config.xml');
        $this->assertNotFalse($config);
        $this->assertSame('0', (string) $config->default->nebula_nft->catalog->subcategory_nav);
    }

    public function testAnEmptyCategoryValueFollowsTheShop(): void
    {
        $this->assertTrue(SubcategoryNav::enabled('', true));
        $this->assertFalse(SubcategoryNav::enabled('', false));
    }

    public function testTheCategoryOverridesTheShopBothWays(): void
    {
        $this->assertTrue(SubcategoryNav::enabled(SubcategoryNav::SHOW, false));
        $this->assertFalse(SubcategoryNav::enabled(SubcategoryNav::HIDE, true));
    }
}
