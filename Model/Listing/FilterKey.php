<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Listing;

use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Module\Manager;
use Magento\Swatches\Model\Plugin\ProductImage;

/**
 * The part of a listing tile's cache key that a layered-navigation filter contributes.
 *
 * Magento_Swatches' ProductImage plugin repaints a configurable tile with a child matching the
 * filter (`?color=56`), matching the raw value in SQL. Rather than re-implement that coercion, the
 * key is the plugin's own outcome: the child it resolved, or nothing when it resolved none. Every
 * raw value that repaints to the same child shares one entry; one that repaints nothing shares the
 * unfiltered entry.
 *
 * getCacheKeyInfo() runs on every cache hit, so the plain listing must stay query-free: the plugin is
 * asked only when a request parameter names one of the product's configurable attribute codes. It reads
 * getParams() as the plugin does, because SEO-URL layered navigation sets filters as route params.
 * The plugin arrives as a Proxy and is skipped when Magento_Swatches is disabled.
 */
class FilterKey
{
    /** Request parameters a listing always or often carries that are never attribute filters. */
    private const NOT_FILTERS = ['id', 'p', 'q', 'product_list_order', 'product_list_dir', 'product_list_limit', 'product_list_mode'];

    public function __construct(
        private readonly Http $request,
        private readonly Manager $modules,
        private readonly ProductImage $productImage
    ) {
    }

    /**
     * `variant=<id>` when core repaints this tile with a child, '' otherwise.
     *
     * @param Product|null $product
     * @param AbstractProduct $block the tile block core's plugin runs against
     * @return string
     */
    public function forProduct(?Product $product, AbstractProduct $block): string
    {
        if ($product === null || $product->getTypeId() !== Configurable::TYPE_CODE) {
            return '';
        }
        $query = array_diff_key((array) $this->request->getParams(), array_flip(self::NOT_FILTERS));
        if ($query === [] || !$this->modules->isEnabled('Magento_Swatches')) {
            return '';
        }
        $type = $product->getTypeInstance();
        if (!$type instanceof Configurable) {
            return '';
        }
        $codes = array_column($type->getConfigurableAttributesAsArray($product), 'attribute_code');
        if (array_intersect_key($query, array_flip($codes)) === []) {
            return '';
        }
        [$shown] = $this->productImage->beforeGetImage($block, $product, ProductImage::CATEGORY_PAGE_GRID_LOCATION);

        return $shown instanceof Product && (int) $shown->getId() !== (int) $product->getId()
            ? 'variant=' . (int) $shown->getId()
            : '';
    }
}
