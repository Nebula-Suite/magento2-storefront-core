<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Product;

use Magento\Catalog\Model\Product;

/**
 * The merchandising parts of the product page heading: the eyebrow source, the category eyebrow, its
 * badge and the key facts. `ProductHeading` asks it for them; nft-core's own answer shows the brand line
 * and nothing else, and nft-pro prefers one that reads the Catalog settings.
 */
interface HeadingProviderInterface
{
    /**
     * Whether the brand line takes the eyebrow place above the product name.
     *
     * @return bool
     */
    public function showsBrand(): bool;

    /**
     * The category line shown above the product name instead of the brand.
     *
     * @param Product $product
     * @return array{label: string, url: string, number: string}|null `number` is the category's two digit
     *     position, or empty. Null when there is no category eyebrow.
     */
    public function categoryEyebrow(Product $product): ?array;

    /**
     * The attribute value shown as a pill at the end of the eyebrow row.
     *
     * @param Product $product
     * @return string Empty for no badge.
     */
    public function badge(Product $product): string;

    /**
     * Whether the merchant listed fact attributes; without them the theme keeps its built-in facts.
     *
     * @return bool
     */
    public function hasConfiguredFacts(): bool;

    /**
     * The key facts under the product name, in configured order.
     *
     * @param Product $product
     * @return list<array{code: string, label: string, value: string}>
     */
    public function facts(Product $product): array;

    /**
     * Whether the key facts show as tiles after the short description instead of under the name.
     *
     * @return bool
     */
    public function factsAsTiles(): bool;

    /**
     * The key facts as tiles, each with its tile label and value.
     *
     * @param Product $product
     * @return list<array{code: string, label: string, value: string}>
     */
    public function tileFacts(Product $product): array;
}
