<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model;

use Magento\Catalog\Model\Product;

/**
 * The Free bundle page layout: always A. A stored B or C (product or shop) waits for NFT Pro.
 */
class BundleLayout implements BundleLayoutInterface
{
    /**
     * @inheritDoc
     */
    public function forProduct(Product $product): string
    {
        return self::A;
    }
}
