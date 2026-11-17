<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Card;

use Magento\Catalog\Model\Product;

/**
 * The labels on one product card, merged from every registered provider and grouped by corner.
 */
class CardLabels
{
    /** Labels kept per corner; the rest are dropped so they never overlap the image. */
    public const MAX_PER_POSITION = 2;

    /**
     * @param array<string, CardLabelProviderInterface> $providers
     */
    public function __construct(private readonly array $providers = [])
    {
    }

    /**
     * The product's labels per corner, highest priority first.
     *
     * @param Product $product
     * @return array<string, list<array{text: string, position: string, priority: int, class: string, image: string}>>
     */
    public function forProduct(Product $product): array
    {
        $merged = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->labelsFor([$product])[(int) $product->getId()] ?? [] as $label) {
                if (in_array($label['position'], CardLabelProviderInterface::POSITIONS, true)) {
                    $merged[$label['position']][] = $label;
                }
            }
        }

        $byPosition = [];
        foreach (CardLabelProviderInterface::POSITIONS as $position) {
            if (isset($merged[$position])) {
                // usort is stable: equal priorities keep provider order.
                usort($merged[$position], static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);
                $byPosition[$position] = array_slice($merged[$position], 0, self::MAX_PER_POSITION);
            }
        }

        return $byPosition;
    }

    /**
     * A cache key part covering every provider's label configuration.
     *
     * @return string
     */
    public function cacheKey(): string
    {
        return implode(',', array_filter(array_map(
            static fn (CardLabelProviderInterface $provider): string => $provider->cacheKey(),
            $this->providers
        )));
    }
}
