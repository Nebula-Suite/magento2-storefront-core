<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Card;

use Magento\Catalog\Model\Product;

/**
 * A source of labels drawn on a product card (and the PDP): over the image, or in a row under the name or
 * the price. Modules register one in the `providers` argument of CardLabels; the card never knows where a
 * label came from.
 *
 * Take every product of a render in one call, so a provider reads its data once rather than per card.
 */
interface CardLabelProviderInterface
{
    public const TOP_START = 'top-start';
    public const TOP_CENTER = 'top-center';
    public const TOP_END = 'top-end';
    public const MIDDLE_START = 'middle-start';
    public const MIDDLE_CENTER = 'middle-center';
    public const MIDDLE_END = 'middle-end';
    public const BOTTOM_START = 'bottom-start';
    public const BOTTOM_CENTER = 'bottom-center';
    public const BOTTOM_END = 'bottom-end';
    public const NEAR_NAME = 'near-name';
    public const NEAR_PRICE = 'near-price';

    /** The nine cells over the image. */
    public const IMAGE_POSITIONS = [
        self::TOP_START, self::TOP_CENTER, self::TOP_END,
        self::MIDDLE_START, self::MIDDLE_CENTER, self::MIDDLE_END,
        self::BOTTOM_START, self::BOTTOM_CENTER, self::BOTTOM_END,
    ];

    /** Inline rows in the card text, under the name and under the price. */
    public const TEXT_POSITIONS = [self::NEAR_NAME, self::NEAR_PRICE];

    public const POSITIONS = [...self::IMAGE_POSITIONS, ...self::TEXT_POSITIONS];

    /**
     * The labels for each product, keyed by product id. A product without labels may be left out.
     *
     * `position` is one of POSITIONS, a higher `priority` stacks first, `class` is appended to the label's
     * own class and `image` is an optional URL (the text then serves as its alt text).
     *
     * @param list<Product> $products
     * @return array<int, list<array{text: string, position: string, priority: int, class: string, image: string}>>
     */
    public function labelsFor(array $products): array;

    /**
     * A cache key part that changes whenever the labels this provider would draw change for any product.
     * Empty when the product's own cache tags already cover it.
     *
     * @return string
     */
    public function cacheKey(): string;
}
