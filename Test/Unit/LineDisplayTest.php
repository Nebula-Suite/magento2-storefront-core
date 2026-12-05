<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface;
use Nebula\NftCore\ViewModel\LineDisplay;
use PHPUnit\Framework\TestCase;

/**
 * A cart or order line shows the item's own values unless an observer of the display event replaces them.
 */
final class LineDisplayTest extends TestCase
{
    public function testWithoutAnObserverTheLineShowsTheItemsOwnValues(): void
    {
        $line = $this->viewModel(static function (): void {
        })->line(new DataObject(['name' => 'Placeholder']), LineDisplay::CONTEXT_CART, 0.0, 0.0);

        $this->assertSame(['name' => 'Placeholder', 'price' => 0.0, 'row_total' => 0.0], $line);
    }

    public function testAnObserverReplacesNameUnitPriceAndRowTotal(): void
    {
        $line = $this->viewModel(static function (array $data): void {
            $data['line']->setData(['name' => 'Starter kit', 'price' => '49.5', 'row_total' => 99]);
        })->line(new DataObject(['name' => 'Placeholder']), LineDisplay::CONTEXT_ORDER, 0.0, 0.0);

        $this->assertSame(['name' => 'Starter kit', 'price' => 49.5, 'row_total' => 99.0], $line);
    }

    public function testTheObserverReceivesTheItemTheContextAndTheFallbackValues(): void
    {
        $item = new DataObject(['name' => 'Tee']);
        $seen = [];
        $this->viewModel(static function (array $data) use (&$seen): void {
            $seen = [$data['item'], $data['context'], $data['line']->getData()];
        })->line($item, LineDisplay::CONTEXT_CART, 12.1, 24.2);

        $this->assertSame([$item, 'cart', ['name' => 'Tee', 'price' => 12.1, 'row_total' => 24.2]], $seen);
    }

    public function testAnEmptyNameOrNonNumericAmountKeepsTheItemsValue(): void
    {
        $line = $this->viewModel(static function (array $data): void {
            $data['line']->setData(['name' => '  ', 'price' => 'free', 'row_total' => null]);
        })->line(new DataObject(['name' => 'Tee']), LineDisplay::CONTEXT_CART, 10.0, 20.0);

        $this->assertSame(['name' => 'Tee', 'price' => 10.0, 'row_total' => 20.0], $line);
    }

    /**
     * A LineDisplay whose event manager hands the dispatch data to $observer.
     *
     * @param callable(array<string, mixed>): void $observer
     * @return LineDisplay
     */
    private function viewModel(callable $observer): LineDisplay
    {
        $events = $this->createMock(ManagerInterface::class);
        $events->expects($this->once())
            ->method('dispatch')
            ->with(LineDisplay::EVENT, $this->anything())
            ->willReturnCallback(static function (string $name, array $data) use ($observer): void {
                $observer($data);
            });

        return new LineDisplay($events);
    }
}
