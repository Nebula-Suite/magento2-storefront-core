<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\Registry;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\AbstractModel as SalesDocument;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Item;
use Magento\Sales\Model\Order\Shipment;

/**
 * An order's invoices, shipments and refunds, for the account and guest pages that list them and
 * the print pages that print one or all of them.
 *
 * The base layout reset strips core's per-type blocks, renderers and totals trees, so these pages
 * are one theme template over this view model. The print controllers register the one document
 * asked for (current_invoice, current_shipment, current_creditmemo); without one, every document
 * of the type is printed, as core does.
 */
class OrderDocuments implements ArgumentInterface
{
    /** Document type => [title with its increment id, the print route's action and id parameter]. */
    private const TYPES = [
        'invoice' => ['Invoice #%1', 'printInvoice', 'invoice_id'],
        'shipment' => ['Shipment #%1', 'printShipment', 'shipment_id'],
        'creditmemo' => ['Refund #%1', 'printCreditmemo', 'creditmemo_id'],
    ];

    public function __construct(
        private readonly UrlInterface $url,
        private readonly Registry $registry
    ) {
    }

    /**
     * @param Order $order the order being viewed
     * @param string $type invoice, shipment or creditmemo
     * @return list<SalesDocument> the one a print page was asked for, else all of the type
     */
    public function documents(Order $order, string $type): array
    {
        $one = $this->registry->registry('current_' . $type);
        if ($one instanceof SalesDocument) {
            return [$one];
        }

        $collection = match ($type) {
            'invoice' => $order->getInvoiceCollection(),
            'shipment' => $order->getShipmentsCollection(),
            'creditmemo' => $order->getCreditmemosCollection(),
            default => null,
        };

        $documents = [];
        foreach ($collection ?: [] as $document) {
            if ($document instanceof SalesDocument) {
                $documents[] = $document;
            }
        }

        return $documents;
    }

    /**
     * @param string $type invoice, shipment or creditmemo
     * @param SalesDocument $document one of the order's documents
     * @return string the heading core gives it, "Invoice #000000006"
     */
    public function title(string $type, SalesDocument $document): string
    {
        return (string) __(self::TYPES[$type][0], $document->getIncrementId());
    }

    /**
     * The document's lines, one per ordered line. A configurable's child is part of its parent's
     * line, as on the order view. A bundle priced per selection keeps its amounts on the child
     * rows and leaves the parent's row total empty, so, as core's bundle renderer does, its
     * choices follow it as child rows with their amounts and the parent carries none.
     *
     * @param SalesDocument $document an invoice, shipment or credit memo
     * @return list<array{item: Item, name: string, sku: string, qty: float, price: float|null, total: float|null, child: bool}>
     */
    public function lines(SalesDocument $document): array
    {
        $lines = [];
        foreach ($document->getAllItems() as $documentItem) {
            $orderItem = $documentItem->getOrderItem();
            if (!$orderItem) {
                continue;
            }
            $child = (bool) $orderItem->getParentItem();
            $calculated = (bool) $orderItem->isChildrenCalculated();
            if ($child && !$calculated) {
                continue;
            }
            $priced = $child || !$calculated;
            $lines[] = [
                'item' => $orderItem,
                'name' => (string) $documentItem->getName(),
                'sku' => (string) $documentItem->getSku(),
                'qty' => (float) $documentItem->getQty(),
                'price' => $priced ? (float) $documentItem->getPrice() : null,
                'total' => $priced ? (float) $documentItem->getRowTotal() : null,
                'child' => $child,
            ];
        }

        return $lines;
    }

    /**
     * The document's totals, in core's order, leaving out what is zero. A credit memo adds its
     * refund adjustments.
     *
     * @param SalesDocument $document an invoice or credit memo
     * @return list<array{label: string, amount: float, grand: bool}>
     */
    public function totals(SalesDocument $document): array
    {
        $rows = [
            [__('Subtotal'), (float) $document->getSubtotal(), false, true],
            [__('Discount'), (float) $document->getDiscountAmount(), false, false],
            [__('Shipping & Handling'), (float) $document->getShippingAmount(), false, false],
        ];
        if ($document instanceof Creditmemo) {
            $rows[] = [__('Adjustment Refund'), (float) $document->getAdjustmentPositive(), false, false];
            $rows[] = [__('Adjustment Fee'), (float) $document->getAdjustmentNegative(), false, false];
        }
        $rows[] = [__('Tax'), (float) $document->getTaxAmount(), false, false];
        $rows[] = [__('Grand Total'), (float) $document->getGrandTotal(), true, true];

        $totals = [];
        foreach ($rows as [$label, $amount, $grand, $always]) {
            if ($always || abs($amount) > 0.0001) {
                $totals[] = ['label' => (string) $label, 'amount' => $amount, 'grand' => $grand];
            }
        }

        return $totals;
    }

    /**
     * @param SalesDocument $document a shipment; any other document has no tracking
     * @return list<array{title: string, number: string}> the carrier and tracking number of each parcel
     */
    public function tracks(SalesDocument $document): array
    {
        if (!$document instanceof Shipment) {
            return [];
        }

        $tracks = [];
        foreach ($document->getAllTracks() as $track) {
            $tracks[] = ['title' => (string) $track->getTitle(), 'number' => (string) $track->getTrackNumber()];
        }

        return $tracks;
    }

    /**
     * @param SalesDocument $document an invoice, shipment or credit memo
     * @return list<array{date: string, comment: string}> the comments the merchant made visible on the storefront
     */
    public function comments(SalesDocument $document): array
    {
        $comments = [];
        foreach ($document->getCommentsCollection() as $comment) {
            if ($comment->getIsVisibleOnFront() && (string) $comment->getComment() !== '') {
                $comments[] = ['date' => (string) $comment->getCreatedAt(), 'comment' => (string) $comment->getComment()];
            }
        }

        return $comments;
    }

    /**
     * @param Order $order the order the documents belong to
     * @param string $type invoice, shipment or creditmemo
     * @param SalesDocument|null $document one document, or null to print all of the type
     * @param bool $guest whether this is a guest page, whose routes read the order from the guest cookie
     * @return string the print page URL
     */
    public function printUrl(Order $order, string $type, ?SalesDocument $document, bool $guest): string
    {
        [, $action, $idParam] = self::TYPES[$type];
        $params = $document ? [$idParam => $document->getId()] : ($guest ? [] : ['order_id' => $order->getId()]);

        return $this->url->getUrl(($guest ? 'sales/guest/' : 'sales/order/') . $action, $params);
    }

    /**
     * @param Order $order the order the page belongs to
     * @param bool $guest whether this is a guest page
     * @return string the order's own page
     */
    public function orderUrl(Order $order, bool $guest): string
    {
        return $guest
            ? $this->url->getUrl('sales/guest/view')
            : $this->url->getUrl('sales/order/view', ['order_id' => $order->getId()]);
    }
}
