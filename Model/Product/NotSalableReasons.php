<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The message the PDP and the product card show for a product that is not salable. The first registered
 * provider with a reason wins; without one the templates keep their own "Out of stock".
 */
class NotSalableReasons implements ArgumentInterface
{
    /**
     * @param array<string, NotSalableReasonProviderInterface> $providers
     */
    public function __construct(private readonly array $providers = [])
    {
    }

    /**
     * The reason for a product that is not salable, or null for a salable product and for plain stock.
     *
     * @param Product $product
     * @return array{text: string, url: string, variant: string}|null
     */
    public function forProduct(Product $product): ?array
    {
        if ($product->isSalable()) {
            return null;
        }

        foreach ($this->providers as $provider) {
            $reason = $provider->reasonFor($product);
            if ($reason !== null && $reason['text'] !== '') {
                return $reason + ['url' => '', 'variant' => NotSalableReasonProviderInterface::VARIANT_NOTICE];
            }
        }

        return null;
    }

    /**
     * A cache key part covering every provider's configuration.
     *
     * @return string
     */
    public function cacheKey(): string
    {
        return implode(',', array_filter(array_map(
            static fn (NotSalableReasonProviderInterface $provider): string => $provider->cacheKey(),
            $this->providers
        )));
    }
}
