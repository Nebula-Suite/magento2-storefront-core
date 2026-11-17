<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The cart cross-sell block the NFT theme declares must obey the same switch as core's.
 *
 * Core gates `checkout.cart.crosssell` with `ifconfig="checkout/cart/crosssell_enabled"` ("Show
 * Cross-sell Items in the Shopping Cart"). The theme declares its own block under that name, so
 * without the attribute a merchant who turned cross-sells off still gets them.
 */
final class CrosssellLayoutTest extends TestCase
{
    private const LAYOUT = __DIR__
        . '/../../../magento2-theme-frontend-nft/Magento_Checkout/layout/checkout_cart_index.xml';

    public function testTheCartCrossSellFollowsTheStoreSetting(): void
    {
        $xml = simplexml_load_file(self::LAYOUT);
        $this->assertNotFalse($xml, 'checkout_cart_index.xml must parse');

        $blocks = $xml->xpath('//block[@class="Magento\Checkout\Block\Cart\Crosssell"]');
        $this->assertNotEmpty($blocks, 'the theme declares a cart cross-sell block');

        foreach ($blocks as $block) {
            $this->assertSame('checkout/cart/crosssell_enabled', (string) $block['ifconfig']);
        }
    }
}
