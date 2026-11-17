<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\DataObject;
use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Item;
use Magento\Sales\Model\Order\Shipment;
use Magento\Sales\Model\ResourceModel\Order\Invoice\Collection as InvoiceCollection;
use Nebula\NftCore\ViewModel\OrderDocuments;
use PHPUnit\Framework\TestCase;

/**
 * An order's invoices, shipments and refunds as the document pages print them: which documents a
 * page shows, their lines and totals, and the print and back links for customers and guests.
 */
final class OrderDocumentsTest extends TestCase
{
    public function testAPrintPageShowsTheOneDocumentItWasAskedFor(): void
    {
        $invoice = $this->createStub(Invoice::class);
        $order = $this->createMock(Order::class);
        $order->expects($this->never())->method('getInvoiceCollection');

        $this->assertSame([$invoice], $this->documents(['current_invoice' => $invoice])->documents($order, 'invoice'));
    }

    public function testOtherwiseEveryDocumentOfTheTypeIsShown(): void
    {
        $first = $this->createStub(Invoice::class);
        $second = $this->createStub(Invoice::class);
        $collection = $this->createStub(InvoiceCollection::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([7 => $first, 9 => $second]));
        $order = $this->createStub(Order::class);
        $order->method('getInvoiceCollection')->willReturn($collection);

        $this->assertSame([$first, $second], $this->documents()->documents($order, 'invoice'));
    }

    /** A configurable's simple child is part of its parent's line, as on the order view. */
    public function testAChildLineIsPartOfItsParentsLine(): void
    {
        $parent = $this->createStub(Item::class);
        $child = $this->createStub(Item::class);
        $child->method('getParentItem')->willReturn($parent);
        $invoice = $this->createStub(Invoice::class);
        $invoice->method('getAllItems')->willReturn([
            new DataObject(['order_item' => $parent, 'name' => 'Hoodie', 'sku' => 'MH01-M-Black', 'qty' => '2', 'price' => '55', 'row_total' => '110']),
            new DataObject(['order_item' => $child, 'name' => 'Hoodie-M-Black', 'sku' => 'MH01-M-Black', 'qty' => '2']),
        ]);

        $this->assertSame([
            ['item' => $parent, 'name' => 'Hoodie', 'sku' => 'MH01-M-Black', 'qty' => 2.0, 'price' => 55.0, 'total' => 110.0, 'child' => false],
        ], $this->documents()->lines($invoice));
    }

    /**
     * A bundle priced per selection keeps its amounts on the child rows and leaves the parent's
     * row total empty, so the children are listed with their amounts and the parent carries none,
     * as core's bundle renderer shows them. Folding the children in lost €68 of a €161 invoice.
     */
    public function testABundlePricedPerSelectionListsItsChoicesWithTheirAmounts(): void
    {
        $bundle = $this->createStub(Item::class);
        $bundle->method('isChildrenCalculated')->willReturn(true);
        $ball = $this->createStub(Item::class);
        $ball->method('getParentItem')->willReturn($bundle);
        $ball->method('isChildrenCalculated')->willReturn(true);
        $invoice = $this->createStub(Invoice::class);
        $invoice->method('getAllItems')->willReturn([
            new DataObject(['order_item' => $bundle, 'name' => 'Yoga Kit', 'sku' => '24-WG080', 'qty' => '1', 'price' => '68', 'row_total' => null]),
            new DataObject(['order_item' => $ball, 'name' => 'Stasis Ball 65 cm', 'sku' => '24-WG082-blue', 'qty' => '1', 'price' => '27', 'row_total' => '27']),
        ]);

        $this->assertSame([
            ['item' => $bundle, 'name' => 'Yoga Kit', 'sku' => '24-WG080', 'qty' => 1.0, 'price' => null, 'total' => null, 'child' => false],
            ['item' => $ball, 'name' => 'Stasis Ball 65 cm', 'sku' => '24-WG082-blue', 'qty' => 1.0, 'price' => 27.0, 'total' => 27.0, 'child' => true],
        ], $this->documents()->lines($invoice));
    }

    public function testAnInvoiceListsItsTotalsWithoutTheZeroOnes(): void
    {
        $invoice = $this->createStub(Invoice::class);
        $invoice->method('getSubtotal')->willReturn(161.0);
        $invoice->method('getShippingAmount')->willReturn(15.0);
        $invoice->method('getGrandTotal')->willReturn(176.0);

        $this->assertSame([
            ['label' => 'Subtotal', 'amount' => 161.0, 'grand' => false],
            ['label' => 'Shipping & Handling', 'amount' => 15.0, 'grand' => false],
            ['label' => 'Grand Total', 'amount' => 176.0, 'grand' => true],
        ], $this->documents()->totals($invoice));
    }

    public function testARefundAddsItsAdjustments(): void
    {
        $refund = $this->createStub(Creditmemo::class);
        $refund->method('getSubtotal')->willReturn(55.0);
        $refund->method('getAdjustmentPositive')->willReturn(5.0);
        $refund->method('getAdjustmentNegative')->willReturn(2.0);
        $refund->method('getGrandTotal')->willReturn(58.0);

        $this->assertSame(
            ['Subtotal', 'Adjustment Refund', 'Adjustment Fee', 'Grand Total'],
            array_column($this->documents()->totals($refund), 'label')
        );
    }

    public function testACustomerPrintsOneDocumentByIdAndAllByOrder(): void
    {
        $order = $this->order();
        $invoice = $this->createStub(Invoice::class);
        $invoice->method('getId')->willReturn(6);
        $documents = $this->documents();

        $this->assertSame('sales/order/printInvoice?invoice_id=6', $documents->printUrl($order, 'invoice', $invoice, false));
        $this->assertSame('sales/order/printShipment?order_id=12', $documents->printUrl($order, 'shipment', null, false));
        $this->assertSame('sales/order/view?order_id=12', $documents->orderUrl($order, false));
    }

    /** The guest routes read the order from the guest cookie, so printing all needs no id. */
    public function testAGuestUsesTheGuestRoutes(): void
    {
        $order = $this->order();
        $refund = $this->createStub(Creditmemo::class);
        $refund->method('getId')->willReturn(3);
        $documents = $this->documents();

        $this->assertSame('sales/guest/printCreditmemo?creditmemo_id=3', $documents->printUrl($order, 'creditmemo', $refund, true));
        $this->assertSame('sales/guest/printInvoice', $documents->printUrl($order, 'invoice', null, true));
        $this->assertSame('sales/guest/view', $documents->orderUrl($order, true));
    }

    public function testAShipmentListsItsTrackingNumbersAndAnInvoiceHasNone(): void
    {
        $shipment = $this->createStub(Shipment::class);
        $shipment->method('getAllTracks')->willReturn([new DataObject(['title' => 'Flat Rate', 'track_number' => 'TRK1'])]);

        $this->assertSame([['title' => 'Flat Rate', 'number' => 'TRK1']], $this->documents()->tracks($shipment));
        $this->assertSame([], $this->documents()->tracks($this->createStub(Invoice::class)));
    }

    public function testOnlyCommentsMadeVisibleOnTheStorefrontAreShown(): void
    {
        $invoice = $this->createStub(Invoice::class);
        $invoice->method('getCommentsCollection')->willReturn([
            new DataObject(['comment' => 'Paid, thanks', 'is_visible_on_front' => 1, 'created_at' => '2026-09-26 08:00:00']),
            new DataObject(['comment' => 'internal note', 'is_visible_on_front' => 0, 'created_at' => '2026-09-26 08:01:00']),
        ]);

        $this->assertSame(
            [['date' => '2026-09-26 08:00:00', 'comment' => 'Paid, thanks']],
            $this->documents()->comments($invoice)
        );
    }

    /** @param array<string, object> $registered what the controller put in the registry */
    private function documents(array $registered = []): OrderDocuments
    {
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $path, ?array $params = null): string => $path . ($params ? '?' . http_build_query($params) : '')
        );
        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturnCallback(static fn (string $key): ?object => $registered[$key] ?? null);

        return new OrderDocuments($url, $registry);
    }

    private function order(): Order
    {
        $order = $this->createStub(Order::class);
        $order->method('getId')->willReturn(12);

        return $order;
    }
}
