<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\TierPrice;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Pricing\PriceInfo\Base as PriceInfo;
use Nebula\NftCore\ViewModel\TierPrices;
use PHPUnit\Framework\TestCase;

/**
 * Tier price sentences on the product page and on grouped rows.
 *
 * The tiers come from the product's own tier_price price, which has already applied the customer
 * group, the website and any catalog rule; the view model only words them. A tier that saves
 * nothing against the final price must not claim a saving.
 */
class TierPricesTest extends TestCase
{
    public function testEachTierBecomesMagentosSentence(): void
    {
        $lines = $this->viewModel()->lines($this->product([
            ['price_qty' => 3, 'amount' => 10.0, 'save' => 17],
            ['price_qty' => 10, 'amount' => 8.5, 'save' => 29],
        ]));

        $this->assertSame([
            'Buy 3 for $10.00 each and save 17%',
            'Buy 10 for $8.50 each and save 29%',
        ], $lines);
    }

    public function testATierThatSavesNothingDoesNotClaimASaving(): void
    {
        $lines = $this->viewModel()->lines($this->product([['price_qty' => 2, 'amount' => 12.0, 'save' => 0]]));

        $this->assertSame(['Buy 2 for $12.00 each'], $lines);
    }

    /** A decimal tier quantity is shown as it is. */
    public function testADecimalQuantityKeepsItsDecimals(): void
    {
        $this->assertSame('Buy 1.5 for $4.00 each and save 5%', $this->viewModel()->sentence(1.5, '$4.00', 5));
    }

    public function testNoTiersIsNoLines(): void
    {
        $this->assertSame([], $this->viewModel()->lines($this->product([])));
    }

    /** The component fills the placeholders in itself, so they must survive rendering. */
    public function testTheTemplateKeepsItsPlaceholders(): void
    {
        $this->assertSame('Buy %1 for %2 each and save %3%', $this->viewModel()->template());
    }

    private function viewModel(): TierPrices
    {
        $currency = $this->createStub(PriceCurrencyInterface::class);
        $currency->method('format')->willReturnCallback(
            static fn (float $amount): string => '$' . number_format($amount, 2, '.', '')
        );

        return new TierPrices($currency);
    }

    /**
     * @param list<array{price_qty: float|int, amount: float, save: int}> $tiers
     */
    private function product(array $tiers): Product
    {
        $list = [];
        $saves = [];
        foreach ($tiers as $tier) {
            $amount = $this->createStub(AmountInterface::class);
            $amount->method('getValue')->willReturn($tier['amount']);
            $list[] = ['price_qty' => $tier['price_qty'], 'price' => $amount];
            $saves[] = [$amount, (float) $tier['save']];
        }

        $tierPrice = $this->createStub(TierPrice::class);
        $tierPrice->method('getTierPriceList')->willReturn($list);
        $tierPrice->method('getSavePercent')->willReturnMap($saves);

        $priceInfo = $this->createStub(PriceInfo::class);
        $priceInfo->method('getPrice')->willReturn($tierPrice);

        $product = $this->createStub(Product::class);
        $product->method('getPriceInfo')->willReturn($priceInfo);

        return $product;
    }
}
