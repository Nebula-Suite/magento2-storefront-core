<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Quote\Model\Quote\Item\AbstractItem;
use Magento\Quote\Model\Quote\Item\Option as ItemOption;

/**
 * Quantities as a shopper types and reads them.
 *
 * A product whose stock item allows decimal quantities ("Qty Uses Decimals") takes 1.5; others
 * take whole numbers, and the qty field says which through its `step`.
 */
class Qty implements ArgumentInterface
{
    public function __construct(
        private readonly StockRegistryInterface $stockRegistry
    ) {
    }

    /**
     * @param Product $product
     * @return bool whether the product's stock takes decimal quantities
     */
    public function isDecimal(Product $product): bool
    {
        return (bool) $this->stockRegistry->getStockItem((int) $product->getId())->getIsQtyDecimal();
    }

    /**
     * A configurable line's stock is its chosen variant's, so that decides.
     *
     * @param AbstractItem $item
     * @return bool
     */
    public function isItemDecimal(AbstractItem $item): bool
    {
        // Declared non-null, but a line without a variant has no such option.
        $option = $item->getOptionByCode('simple_product');
        $product = $option instanceof ItemOption ? $option->getProduct() : $item->getProduct();

        return $this->isDecimal($product);
    }
}
