<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\Data\StockStatusInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\Store;
use Nebula\NftCore\Model\QtyLeft;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * "Only N left" counts what can still be sold: MSI's salable qty when MSI is installed, core's
 * legacy rule when it is not, and nothing for a product whose stock is not managed.
 */
final class QtyLeftTest extends TestCase
{
    public function testWithMsiTheSalableQtyOfTheWebsiteStockCounts(): void
    {
        $qtyLeft = new QtyLeft($this->modules(true), $this->msi(salable: 3.0), $this->legacy(qty: 100.0), new NullLogger());

        $this->assertSame(3.0, $qtyLeft->get($this->product()));
    }

    public function testWithMsiAnUnmanagedProductHasNoCount(): void
    {
        $qtyLeft = new QtyLeft($this->modules(true), $this->msi(salable: 3.0, managed: false), $this->legacy(qty: 100.0), new NullLogger());

        $this->assertNull($qtyLeft->get($this->product()));
    }

    public function testWithoutMsiTheIndexedQtyLessTheThresholdCounts(): void
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects($this->never())->method('get');

        $qtyLeft = new QtyLeft($this->modules(false), $objectManager, $this->legacy(qty: 10.0, minQty: 2.0), new NullLogger());

        $this->assertSame(8.0, $qtyLeft->get($this->product()));
    }

    public function testAFailingMsiLookupFallsBackToTheLegacyNumbersAndSaysSo(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willThrowException(new \RuntimeException('no stock for website'));
        // The legacy number can overstate on an MSI shop, so the fallback must not be silent.
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')
            ->with($this->stringContains('MSI'), $this->callback(
                static fn (array $context): bool => $context['sku'] === 'SKU-1'
                    && $context['exception'] instanceof \RuntimeException
            ));

        $qtyLeft = new QtyLeft($this->modules(true), $objectManager, $this->legacy(qty: 4.0), $logger);

        $this->assertSame(4.0, $qtyLeft->get($this->product()));
    }

    public function testABrokenMsiLookupIsLoggedOncePerRequestNotPerVariant(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willThrowException(new \RuntimeException('no stock for website'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning');

        // One shared service per request, as the DI container gives it; three variants on one page.
        $qtyLeft = new QtyLeft($this->modules(true), $objectManager, $this->legacy(qty: 4.0), $logger);
        for ($variant = 0; $variant < 3; $variant++) {
            $this->assertSame(4.0, $qtyLeft->get($this->product()));
        }
    }

    public function testWithoutMsiNothingIsLeftAtZeroStockEvenWithBackorders(): void
    {
        // A negative out-of-stock threshold (backorders) makes stock less threshold positive: at 0
        // with a threshold of -10, core's Stockqty block shows nothing, not "Only 10 left".
        $qtyLeft = new QtyLeft(
            $this->modules(false),
            $this->createStub(ObjectManagerInterface::class),
            $this->legacy(qty: 0.0, minQty: -10.0),
            new NullLogger()
        );

        $this->assertSame(0.0, $qtyLeft->get($this->product()));
    }

    public function testWithoutMsiBackorderStockAboveZeroCountsAsCoreDoes(): void
    {
        $qtyLeft = new QtyLeft(
            $this->modules(false),
            $this->createStub(ObjectManagerInterface::class),
            $this->legacy(qty: 2.0, minQty: -10.0),
            new NullLogger()
        );

        $this->assertSame(12.0, $qtyLeft->get($this->product()));
    }

    public function testWithoutMsiAnUnmanagedProductHasNoCount(): void
    {
        $qtyLeft = new QtyLeft(
            $this->modules(false),
            $this->createStub(ObjectManagerInterface::class),
            $this->legacy(qty: 4.0, managed: false),
            new NullLogger()
        );

        $this->assertNull($qtyLeft->get($this->product()));
    }

    private function modules(bool $msi): ModuleListInterface
    {
        $list = $this->createStub(ModuleListInterface::class);
        $list->method('has')->willReturn($msi);

        return $list;
    }

    /**
     * MSI's three services as plain objects: the harness has no MSI, and QtyLeft only calls them.
     */
    private function msi(float $salable, bool $managed = true): ObjectManagerInterface
    {
        $stock = new class {
            public function getStockId(): int
            {
                return 2;
            }
        };
        $resolver = new class ($stock) {
            public function __construct(private readonly object $stock)
            {
            }

            public function execute(int $websiteId): object
            {
                return $this->stock;
            }
        };
        $configs = new class ($managed) {
            public function __construct(private readonly bool $managed)
            {
            }

            public function execute(string $sku, int $stockId): object
            {
                $managed = $this->managed;

                return new class ($managed) {
                    public function __construct(private readonly bool $managed)
                    {
                    }

                    public function isManageStock(): bool
                    {
                        return $this->managed;
                    }
                };
            }
        };
        $salableQty = new class ($salable) {
            public function __construct(private readonly float $salable)
            {
            }

            public function execute(string $sku, int $stockId): float
            {
                return $sku === 'SKU-1' && $stockId === 2 ? $this->salable : -1.0;
            }
        };

        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap([
            ['Magento\\InventorySalesApi\\Model\\StockByWebsiteIdResolverInterface', $resolver],
            ['Magento\\InventoryConfigurationApi\\Api\\GetStockItemConfigurationInterface', $configs],
            ['Magento\\InventorySalesApi\\Api\\GetProductSalableQtyInterface', $salableQty],
        ]);

        return $objectManager;
    }

    private function legacy(float $qty, float $minQty = 0.0, bool $managed = true): StockRegistryInterface
    {
        $item = $this->createStub(StockItemInterface::class);
        $item->method('getManageStock')->willReturn($managed);
        $item->method('getMinQty')->willReturn($minQty);
        $status = $this->createStub(StockStatusInterface::class);
        $status->method('getQty')->willReturn($qty);

        $registry = $this->createStub(StockRegistryInterface::class);
        $registry->method('getStockItem')->willReturn($item);
        $registry->method('getStockStatus')->willReturn($status);

        return $registry;
    }

    private function product(): Product
    {
        $store = $this->createStub(Store::class);
        $store->method('getWebsiteId')->willReturn(1);

        // A real product holding real data; only its store and its SKU (which asks the type
        // instance) are fixed, as in BundleCardsTest.
        $product = new class ($store) extends Product {
            public function __construct(private readonly Store $storeForTest)
            {
            }

            public function getStore()
            {
                return $this->storeForTest;
            }

            public function getSku()
            {
                return $this->getData('sku');
            }
        };
        $product->setData(['entity_id' => 11, 'sku' => 'SKU-1']);

        return $product;
    }
}
