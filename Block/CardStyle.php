<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Block;

use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;
use Nebula\StorefrontCore\Model\Card\CardLabels;
use Nebula\StorefrontCore\Model\MediaImageSize;
use Nebula\StorefrontCore\Model\Product\NotSalableReasons;
use Nebula\StorefrontCore\Model\Variant\Registry;
use Nebula\StorefrontCore\ViewModel\CardFields;
use Nebula\StorefrontCore\ViewModel\ThemeConfig;

/**
 * Resolves the active product-card style variant for the catalog grid.
 *
 * Product cards are page-level/repeated, so they join the variant registry as a
 * "style variant" (the manifest carries wrapper class tokens under `classes`)
 * rather than a dispatcher-rendered template variant: the consuming templates
 * (product/list.phtml and the catalog-widget grid.phtml) ask this block for the
 * active card's wrapper class and apply it to the card `<li>`. Both templates
 * obtain it with $block->getLayout()->createBlock(CardStyle::class), so the
 * catalog-widget block (which has no Nebula Storefront view models wired) can use it too.
 *
 * The stored key is validated against the registry; an unknown/missing value
 * falls back to the registry default, and an empty registry falls back to the
 * caller's literal default — so the grid is never broken by config.
 *
 * It also hands both templates the card's optional brand, chip, size and badge fields (CardFields).
 */
class CardStyle extends Template
{
    /** The 1.5rem height cap of a label image in the theme's card.css, in pixels. */
    private const LABEL_IMAGE_HEIGHT = 24;

    private const TYPE = 'card';

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly Registry $variantRegistry,
        private readonly ThemeConfig $themeConfig,
        private readonly CardFields $cardFields,
        private readonly CardLabels $cardLabels,
        private readonly NotSalableReasons $notSalableReasons,
        private readonly MediaImageSize $imageSize,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The active, validated card variant key. Delegates to ThemeConfig so the
     * resolution precedence (explicit admin choice → active skin → registry
     * default) is shared with the header/menu/footer components.
     */
    public function variant(): string
    {
        return $this->themeConfig->cardVariant();
    }

    /**
     * The wrapper class string for the card `<li>` of the active variant, or the
     * caller's fallback if the variant/manifest does not define one.
     */
    public function liClass(string $fallback = 'group flex h-full flex-col'): string
    {
        $manifest = $this->variantRegistry->get(self::TYPE, $this->variant());
        $class = $manifest['classes']['li'] ?? '';

        return is_string($class) && $class !== '' ? $class : $fallback;
    }

    /**
     * The card's optional brand, chip, size and badge fields for one product.
     *
     * @param Product $product
     * @return array{brand: string, chips: list<array{code: string, label: string, value: string}>, size: array{label: string, value: string}, badge: string}
     */
    public function fields(Product $product): array
    {
        return $this->cardFields->forProduct($product);
    }

    /**
     * The labels drawn over the card image for one product, per corner.
     *
     * @param Product $product
     * @return array<string, list<array{text: string, position: string, priority: int, class: string, image: string}>>
     */
    public function labels(Product $product): array
    {
        return array_map(
            fn (array $corner): array => array_map($this->withImageSize(...), $corner),
            $this->cardLabels->forProduct($product)
        );
    }

    /**
     * @param array{text: string, position: string, priority: int, class: string, image: string} $label
     * @return array{text: string, position: string, priority: int, class: string, image: string, width?: int,
     *     height?: int}
     */
    private function withImageSize(array $label): array
    {
        $image = $label['image'];

        return $image === '' ? $label : $label + ($this->imageSize->of($image, self::LABEL_IMAGE_HEIGHT) ?? []);
    }

    /**
     * Why a product that is not salable cannot be ordered, or null for plain stock.
     *
     * @param Product $product
     * @return array{text: string, url: string, variant: string}|null
     */
    public function notSalableReason(Product $product): ?array
    {
        return $this->notSalableReasons->forProduct($product);
    }

    /**
     * A cache key part that changes whenever the configured card fields, label or not salable providers change.
     *
     * @return string
     */
    public function fieldsKey(): string
    {
        return $this->cardFields->cacheKey() . '|' . $this->cardLabels->cacheKey() . '|' . $this->notSalableReasons->cacheKey();
    }
}
