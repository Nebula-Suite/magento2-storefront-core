<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Resolves a product image URL for a given image role, for templates that are
 * not product blocks (cart, mini cart) and so lack getImage(). Roles come from
 * the theme view.xml (for example cart_page_product_thumbnail).
 */
class ProductImage implements ArgumentInterface
{
    public function __construct(
        private readonly ImageHelper $imageHelper,
        private readonly ProductResource $productResource
    ) {
    }

    public function url(ProductInterface $product, string $imageId): string
    {
        return $this->imageHelper->init($product, $imageId)->getUrl();
    }

    /**
     * Same as url(), for products loaded without their image attributes (a grouped product's
     * associated items). Falls back to the thumbnail when the product has no small image.
     *
     * @param Product $product
     * @param string $imageId A view.xml image id.
     * @return string
     */
    public function urlWithImageAttributes(Product $product, string $imageId): string
    {
        if (!$this->hasImage($product->getData('small_image'))) {
            $raw = $this->productResource->getAttributeRawValue(
                (int) $product->getId(),
                ['small_image', 'thumbnail'],
                (int) $product->getStoreId()
            );
            $raw = is_array($raw) ? $raw : [];
            $image = $this->hasImage($raw['small_image'] ?? null) ? $raw['small_image'] : ($raw['thumbnail'] ?? null);
            if ($this->hasImage($image)) {
                $product->setData('small_image', $image);
            }
        }

        return $this->url($product, $imageId);
    }

    /**
     * @param mixed $value
     * @return bool
     */
    private function hasImage(mixed $value): bool
    {
        return is_string($value) && $value !== '' && $value !== 'no_selection';
    }
}
