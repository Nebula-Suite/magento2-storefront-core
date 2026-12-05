<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * The name and amounts a cart or order line shows, with a hook for a module to replace them.
 *
 * Templates pass the item's own values; observers of `nebula_nft_line_display` may overwrite
 * `name`, `price` (unit) and `row_total` on the `line` transport. Values are plain strings and
 * floats; the template escapes and formats them.
 */
class LineDisplay implements ArgumentInterface
{
    public const EVENT = 'nebula_nft_line_display';
    public const CONTEXT_CART = 'cart';
    public const CONTEXT_ORDER = 'order';

    public function __construct(
        private readonly ManagerInterface $eventManager,
    ) {
    }

    /**
     * Resolve what a line shows, falling back to the given item values.
     *
     * @param DataObject $item Quote item or order item.
     * @param string $context self::CONTEXT_CART or self::CONTEXT_ORDER.
     * @param float $price Unit price the template would show without a module.
     * @param float $rowTotal Row total the template would show without a module.
     * @return array{name: string, price: float, row_total: float}
     */
    public function line(DataObject $item, string $context, float $price, float $rowTotal): array
    {
        $fallback = ['name' => (string) $item->getData('name'), 'price' => $price, 'row_total' => $rowTotal];
        $transport = new DataObject($fallback);
        $this->eventManager->dispatch(self::EVENT, [
            'item' => $item,
            'context' => $context,
            'line' => $transport,
        ]);

        $name = $transport->getData('name');
        return [
            'name' => is_scalar($name) && trim((string) $name) !== '' ? (string) $name : $fallback['name'],
            'price' => $this->amount($transport->getData('price'), $price),
            'row_total' => $this->amount($transport->getData('row_total'), $rowTotal),
        ];
    }

    /**
     * A numeric observer value as float, else the fallback.
     *
     * @param mixed $value
     * @param float $fallback
     * @return float
     */
    private function amount(mixed $value, float $fallback): float
    {
        return is_numeric($value) ? (float) $value : $fallback;
    }
}
