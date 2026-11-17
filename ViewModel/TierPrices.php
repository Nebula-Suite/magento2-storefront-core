<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\TierPrice;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Tier prices ("Buy 3 for $10.00 each and save 17%") for the product page.
 *
 * Reads the product's own tier_price price, which already applies the customer
 * group, the website and the catalog price rules. The amount's value carries
 * only the adjustments the tax display setting includes, so it is the price the
 * shopper sees elsewhere on the page.
 * The sentence is Magento's own translatable string.
 */
class TierPrices implements ArgumentInterface
{
    public function __construct(
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    /**
     * One sentence per tier the shopper qualifies for.
     *
     * @param Product $product
     * @return list<string>
     */
    public function lines(Product $product): array
    {
        $tierPrice = $product->getPriceInfo()->getPrice(TierPrice::PRICE_CODE);
        if (!$tierPrice instanceof TierPrice) {
            return [];
        }

        $lines = [];
        foreach ($tierPrice->getTierPriceList() as $tier) {
            $amount = $tier['price'] ?? null;
            if (!$amount instanceof \Magento\Framework\Pricing\Amount\AmountInterface) {
                continue;
            }
            $lines[] = $this->sentence(
                (float) $tier['price_qty'],
                $this->priceCurrency->format((float) $amount->getValue(), false),
                (int) $tierPrice->getSavePercent($amount)
            );
        }

        return $lines;
    }

    /**
     * The sentence with its placeholders left in, for a component that fills them in itself.
     *
     * @return string
     */
    public function template(): string
    {
        return (string) __('Buy %1 for %2 each and save %3%', '%1', '%2', '%3');
    }

    /**
     * @param float $qty the tier's minimum quantity
     * @param string $price the formatted unit price at that tier
     * @param int $save whole percent saved against the final price
     * @return string
     */
    public function sentence(float $qty, string $price, int $save): string
    {
        $qtyText = rtrim(rtrim(number_format($qty, 4, '.', ''), '0'), '.');
        if ($save <= 0) {
            return (string) __('Buy %1 for %2 each', $qtyText, $price);
        }

        return (string) __('Buy %1 for %2 each and save %3%', $qtyText, $price, $save);
    }
}
