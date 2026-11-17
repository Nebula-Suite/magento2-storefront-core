<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\UrlInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;
use Nebula\Checkout\ViewModel\OrderItemOptions;
use Nebula\NftCore\ViewModel\OptionalViewModel;
use Nebula\NftCore\ViewModel\OrderPages;
use PHPUnit\Framework\TestCase;

/**
 * The order pages' extras: option lines borrowed from the checkout when it is installed, and the
 * tabs to an order's documents.
 */
final class OrderPagesTest extends TestCase
{
    public function testOptionLinesComeFromTheCheckoutsReader(): void
    {
        $item = $this->createStub(Item::class);
        $reader = $this->createMock(OrderItemOptions::class);
        $reader->expects($this->once())->method('lines')->with($item)->willReturn([['label' => 'Size', 'value' => 'M']]);

        $this->assertSame([['label' => 'Size', 'value' => 'M']], $this->pages($reader)->itemOptions($item));
    }

    /** Without the checkout the template keeps its own rendering, so null, not an empty list. */
    public function testWithoutTheCheckoutThereAreNoOptionLines(): void
    {
        $this->assertNull($this->pages(null)->itemOptions($this->createStub(Item::class)));
    }

    public function testAnOrderWithoutDocumentsHasNoTabs(): void
    {
        $this->assertSame([], $this->pages(null)->tabs($this->order(false, false, false), 'view', false));
    }

    public function testACustomerSeesTheDocumentsTheOrderHasWithTheCurrentOneMarked(): void
    {
        $tabs = $this->pages(null)->tabs($this->order(true, false, true), 'invoice', false);

        $this->assertSame([
            ['label' => 'Items Ordered', 'url' => 'sales/order/view?order_id=12', 'current' => false],
            ['label' => 'Invoices', 'url' => 'sales/order/invoice?order_id=12', 'current' => true],
            ['label' => 'Refunds', 'url' => 'sales/order/creditmemo?order_id=12', 'current' => false],
        ], $tabs);
    }

    /** The guest routes read the order from the guest cookie, so they carry no order id. */
    public function testAGuestsTabsUseTheGuestRoutes(): void
    {
        $tabs = $this->pages(null)->tabs($this->order(false, true, false), 'view', true);

        $this->assertSame(['sales/guest/view', 'sales/guest/shipment'], array_column($tabs, 'url'));
        $this->assertSame(['Items Ordered', 'Order Shipments'], array_column($tabs, 'label'));
    }

    private function pages(?OrderItemOptions $reader): OrderPages
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            static fn (): OrderItemOptions => $reader ?? throw new \RuntimeException('not installed')
        );
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $path, ?array $params = null): string => $path . ($params ? '?' . http_build_query($params) : '')
        );

        return new OrderPages($url, new OptionalViewModel($objectManager));
    }

    private function order(bool $invoices, bool $shipments, bool $creditmemos): Order
    {
        $order = $this->createStub(Order::class);
        $order->method('getId')->willReturn(12);
        $order->method('hasInvoices')->willReturn($invoices);
        $order->method('hasShipments')->willReturn($shipments);
        $order->method('hasCreditmemos')->willReturn($creditmemos);

        return $order;
    }
}
