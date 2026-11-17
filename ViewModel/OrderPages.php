<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item;

/**
 * What the customer account's order pages print beyond the order itself: each line's chosen
 * options, and the tabs to the order's invoices, shipments and refunds.
 *
 * The option lines come from Nebula_Checkout's OrderItemOptions, the same reader the success page
 * uses, through OptionalViewModel: this package does not require the checkout, and without it the
 * template keeps its own shorter rendering.
 */
class OrderPages implements ArgumentInterface
{
    /** Tab key => [label, the Order method that says whether the order has any]. */
    private const TABS = [
        'view' => ['Items Ordered', null],
        'invoice' => ['Invoices', 'hasInvoices'],
        'shipment' => ['Order Shipments', 'hasShipments'],
        'creditmemo' => ['Refunds', 'hasCreditmemos'],
    ];

    public function __construct(
        private readonly UrlInterface $url,
        private readonly OptionalViewModel $optional
    ) {
    }

    /**
     * @param Item $item a visible order item
     * @return list<array{label: string, value: string}>|null null when Nebula_Checkout is absent
     */
    public function itemOptions(Item $item): ?array
    {
        return $this->optional->get(\Nebula\Checkout\ViewModel\OrderItemOptions::class)?->lines($item);
    }

    /**
     * The tabs between an order and its documents, as core's order pages link them. An order
     * with no invoice, shipment or refund gets none, since a lone "Items Ordered" tab goes nowhere.
     *
     * @param Order $order the order being viewed
     * @param string $current the tab of the page being rendered (view, invoice, shipment, creditmemo)
     * @param bool $guest whether the page is the guest order view, whose routes carry no order id
     * @return list<array{label: string, url: string, current: bool}>
     */
    public function tabs(Order $order, string $current, bool $guest): array
    {
        $tabs = [];
        foreach (self::TABS as $key => [$label, $has]) {
            if ($has !== null && !$order->{$has}()) {
                continue;
            }
            $tabs[] = [
                'label' => (string) __($label),
                'url' => $guest
                    ? $this->url->getUrl('sales/guest/' . $key)
                    : $this->url->getUrl('sales/order/' . $key, ['order_id' => $order->getId()]),
                'current' => $key === $current,
            ];
        }

        return count($tabs) > 1 ? $tabs : [];
    }
}
