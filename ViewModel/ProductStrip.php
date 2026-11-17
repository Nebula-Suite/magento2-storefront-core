<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Catalog\Pricing\Price\FinalPriceInterface;
use Magento\Framework\Locale\FormatInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Records and currency for the recently viewed and recently compared strips.
 *
 * A record lives in the visitor's localStorage and is shown on later pages, possibly after a
 * currency switch, so it keeps the price in the base currency: Magento's price amounts are in the
 * current currency, and record() divides the rate back out. The page showing a strip declares
 * money(), and web/ts/util/product-strip.ts multiplies its rate in and labels the price per
 * product type the way core's recently viewed widget does.
 */
class ProductStrip implements ArgumentInterface
{
    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly FormatInterface $localeFormat
    ) {
    }

    /**
     * One strip record for a product.
     *
     * @param Product $product
     * @param string $url the product URL to link to
     * @param string $image the card image URL
     * @return array{id: int, url: string, name: string, amount: array{type: string, min: float, max: float},
     *     image: string}
     */
    public function record(Product $product, string $url, string $image): array
    {
        $finalPrice = $product->getPriceInfo()->getPrice(FinalPrice::PRICE_CODE);
        [$min, $max] = $finalPrice instanceof FinalPriceInterface
            ? [$finalPrice->getMinimalPrice()->getValue(), $finalPrice->getMaximalPrice()->getValue()]
            : [$finalPrice->getAmount()->getValue(), $finalPrice->getAmount()->getValue()];
        $rate = $this->rate();

        return [
            'id' => (int) $product->getId(),
            'url' => $url,
            'name' => (string) $product->getName(),
            'amount' => [
                'type' => (string) $product->getTypeId(),
                'min' => round((float) $min / $rate, 4),
                'max' => round((float) $max / $rate, 4),
            ],
            'image' => $image,
        ];
    }

    /**
     * The current currency, for the section that renders a strip.
     *
     * @return array{rate: float, priceFormat: array<string, mixed>, pattern: string,
     *     labels: array{from: string, to: string, asLowAs: string, startingAt: string}}
     */
    public function money(): array
    {
        $priceFormat = $this->localeFormat->getPriceFormat();

        return [
            'rate' => $this->rate(),
            'priceFormat' => $priceFormat,
            'pattern' => (string) ($priceFormat['pattern'] ?? '%s'),
            'labels' => [
                'from' => (string) __('From'),
                'to' => (string) __('To'),
                'asLowAs' => (string) __('As low as:'),
                'startingAt' => (string) __('Starting at'),
            ],
        ];
    }

    /**
     * @return float base to current currency rate; 1 when the store reports none
     */
    private function rate(): float
    {
        $rate = (float) $this->storeManager->getStore()->getCurrentCurrencyRate();

        return $rate > 0 ? $rate : 1.0;
    }
}
