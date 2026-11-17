<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Resolves a product image URL for a given image role, for templates that are
 * not product blocks (cart, mini cart) and so lack getImage(). Roles come from
 * the theme view.xml (for example cart_page_product_thumbnail).
 */
class ProductImage implements ArgumentInterface
{
    public function __construct(
        private readonly ImageHelper $imageHelper
    ) {
    }

    public function url(ProductInterface $product, string $imageId): string
    {
        return $this->imageHelper->init($product, $imageId)->getUrl();
    }
}
