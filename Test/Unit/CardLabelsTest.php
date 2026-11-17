<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Product;
use Nebula\NftCore\Model\Card\BadgeProvider;
use Nebula\NftCore\Model\Card\CardLabelProviderInterface;
use Nebula\NftCore\Model\Card\CardLabels;
use Nebula\NftCore\ViewModel\CardFields;
use PHPUnit\Framework\TestCase;

/**
 * The card's labels: every provider's labels grouped by corner, highest priority first, capped per corner.
 */
final class CardLabelsTest extends TestCase
{
    public function testWithoutProvidersACardHasNoLabels(): void
    {
        $this->assertSame([], (new CardLabels())->forProduct($this->product(5)));
    }

    public function testTheBadgeIsALabelAtTopStartInTheBadgeLook(): void
    {
        $fields = $this->createStub(CardFields::class);
        $fields->method('badge')->willReturn('Sensitive');

        $labels = (new CardLabels(['badge' => new BadgeProvider($fields)]))->forProduct($this->product(5));

        $this->assertSame(
            ['top-start' => [['text' => 'Sensitive', 'position' => 'top-start', 'priority' => 0, 'class' => 'card-badge', 'image' => '']]],
            $labels
        );
    }

    public function testAProductWithoutABadgeValueGetsNoBadgeLabel(): void
    {
        $fields = $this->createStub(CardFields::class);
        $fields->method('badge')->willReturn('');

        $this->assertSame([], (new CardLabels(['badge' => new BadgeProvider($fields)]))->forProduct($this->product(5)));
    }

    public function testLabelsStackByPriorityAndAreCappedPerCorner(): void
    {
        $labels = new CardLabels([
            'a' => $this->provider([$this->label('Low', 'top-end', 1), $this->label('Mid', 'top-end', 5)]),
            'b' => $this->provider([$this->label('High', 'top-end', 9), $this->label('Corner', 'bottom-start', 0)]),
        ]);

        $result = $labels->forProduct($this->product(5));

        $this->assertSame(['High', 'Mid'], array_column($result['top-end'], 'text'));
        $this->assertSame(['Corner'], array_column($result['bottom-start'], 'text'));
        $this->assertSame(['top-end', 'bottom-start'], array_keys($result));
    }

    public function testGridCellsAndTextRowsAreKeptInPositionOrder(): void
    {
        $labels = new CardLabels(['a' => $this->provider([
            $this->label('Price', 'near-price', 0),
            $this->label('Centre', 'middle-center', 0),
            $this->label('Name', 'near-name', 0),
            $this->label('Top', 'top-center', 0),
        ])]);

        $result = $labels->forProduct($this->product(5));

        $this->assertSame(['top-center', 'middle-center', 'near-name', 'near-price'], array_keys($result));
    }

    public function testALabelInAnUnknownCornerIsDropped(): void
    {
        $labels = new CardLabels(['a' => $this->provider([$this->label('Lost', 'middle', 0)])]);

        $this->assertSame([], $labels->forProduct($this->product(5)));
    }

    public function testTheCacheKeyJoinsTheProviderKeysThatHaveOne(): void
    {
        $labels = new CardLabels([
            'a' => $this->provider([], 'v1'),
            'b' => $this->provider([], ''),
            'c' => $this->provider([], 'v7'),
        ]);

        $this->assertSame('v1,v7', $labels->cacheKey());
    }

    /**
     * @return array{text: string, position: string, priority: int, class: string, image: string}
     */
    private function label(string $text, string $position, int $priority): array
    {
        return ['text' => $text, 'position' => $position, 'priority' => $priority, 'class' => '', 'image' => ''];
    }

    /**
     * @param list<array{text: string, position: string, priority: int, class: string, image: string}> $labels
     */
    private function provider(array $labels, string $key = ''): CardLabelProviderInterface
    {
        $provider = $this->createStub(CardLabelProviderInterface::class);
        $provider->method('labelsFor')->willReturn([5 => $labels]);
        $provider->method('cacheKey')->willReturn($key);

        return $provider;
    }

    private function product(int $id): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn($id);

        return $product;
    }
}
