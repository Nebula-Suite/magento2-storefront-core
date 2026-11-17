<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Item\Option;
use Nebula\NftCore\ViewModel\Qty;
use PHPUnit\Framework\TestCase;

/**
 * Whether a qty field takes decimals: the stock item says so, and for a configurable cart line it is
 * the chosen variant's stock item, not the parent's.
 */
final class QtyTest extends TestCase
{
    public function testTheStockItemDecides(): void
    {
        $qty = new Qty($this->registry([5 => true, 6 => false]));

        $this->assertTrue($qty->isDecimal($this->product(5)));
        $this->assertFalse($qty->isDecimal($this->product(6)));
    }

    public function testAConfigurableLineAsksItsVariant(): void
    {
        $qty = new Qty($this->registry([10 => false, 11 => true]));

        $option = $this->createStub(Option::class);
        $option->method('getProduct')->willReturn($this->product(11));
        $item = $this->createStub(Item::class);
        $item->method('getOptionByCode')->willReturnMap([['simple_product', $option]]);
        $item->method('getProduct')->willReturn($this->product(10));

        $this->assertTrue($qty->isItemDecimal($item));
    }

    public function testAPlainLineAsksItsProduct(): void
    {
        $qty = new Qty($this->registry([10 => true]));

        $item = $this->createStub(Item::class);
        $item->method('getOptionByCode')->willReturn(null);
        $item->method('getProduct')->willReturn($this->product(10));

        $this->assertTrue($qty->isItemDecimal($item));
    }

    /**
     * @param array<int, bool> $decimal product id => is_qty_decimal
     */
    private function registry(array $decimal): StockRegistryInterface
    {
        $registry = $this->createStub(StockRegistryInterface::class);
        $registry->method('getStockItem')->willReturnCallback(function (int $id) use ($decimal): StockItemInterface {
            $item = $this->createStub(StockItemInterface::class);
            $item->method('getIsQtyDecimal')->willReturn($decimal[$id] ?? false);

            return $item;
        });

        return $registry;
    }

    private function product(int $id): Product
    {
        $product = (new \ReflectionClass(Product::class))->newInstanceWithoutConstructor();
        $product->setData('entity_id', $id);

        return $product;
    }
}
