<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model;

use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Which bundle page layout a bundle product renders: A, B or C.
 *
 * Free renders layout A only. NFT Pro registers the resolver that reads the product's own
 * choice and the shop setting.
 */
interface BundleLayoutInterface extends ArgumentInterface
{
    public const ATTRIBUTE = 'nebula_bundle_layout';
    public const XML_PATH = 'nebula_nft/catalog/bundle_layout';

    public const A = 'a';
    public const B = 'b';
    public const C = 'c';

    public const KEYS = [self::A, self::B, self::C];

    /**
     * Resolve the layout key for a bundle product.
     *
     * @param Product $product
     * @return string one of KEYS
     */
    public function forProduct(Product $product): string;
}
