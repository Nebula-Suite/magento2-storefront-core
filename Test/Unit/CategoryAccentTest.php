<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category\Collection;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\NftCore\Model\Product\CategoryResolver;
use Nebula\NftCore\ViewModel\CategoryAccent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The accent colour a product page takes from the category its eyebrow names.
 */
class CategoryAccentTest extends TestCase
{
    public function testTheAccentIsTakenFromTheCategoryAtTheEyebrowDepth(): void
    {
        $colour = $this->viewModel('2', '12,11,10', [10 => '#111111', 11 => '#6a527e', 12 => '#222222'])->colour($this->product());

        $this->assertSame('#6a527e', $colour);
    }

    public function testADepthBeyondThePathFallsBackToTheDeepestCategory(): void
    {
        $colour = $this->viewModel('9', '12,11,10', [12 => '#222222'])->colour($this->product());

        $this->assertSame('#222222', $colour);
    }

    public function testNoColourWhenTheCategoryHasNoColour(): void
    {
        $this->assertSame('', $this->viewModel('1', '11,10', [11 => ''])->colour($this->product()));
    }

    public function testNoStyleWhenTheProductHasNoCategory(): void
    {
        $this->assertSame('', (new CategoryAccent(
            $this->scopeConfig('1'),
            $this->createStub(CategoryResolver::class),
            $this->createStub(CollectionFactory::class)
        ))->colour($this->product()));
    }

    /**
     * @param string $value
     * @param string $expected
     */
    #[DataProvider('colours')]
    public function testOnlyAColourSurvivesSanitising(string $value, string $expected): void
    {
        $this->assertSame($expected, CategoryAccent::sanitise($value));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function colours(): array
    {
        return [
            'hex' => ['#6a527e', '#6a527e'],
            'short hex' => ['#fa0', '#fa0'],
            'hex with alpha' => ['#6a527e80', '#6a527e80'],
            'rgb' => [' rgb(106, 82, 126) ', 'rgb(106, 82, 126)'],
            'hsl' => ['hsl(270 20% 41%)', 'hsl(270 20% 41%)'],
            'empty' => ['', ''],
            'name' => ['red', ''],
            'declaration break out' => ['#fff;background:url(//evil)', ''],
            'quote break out' => ['#fff" onload="x', ''],
            'function with url' => ['rgb(url(x))', ''],
            'bad hex length' => ['#12345', ''],
        ];
    }

    /**
     * @param string $depth
     * @param string $pathInStore
     * @param array<int, string> $values attribute value by category id
     * @return CategoryAccent
     */
    private function viewModel(string $depth, string $pathInStore, array $values): CategoryAccent
    {
        $category = $this->createStub(Category::class);
        $category->method('getPathInStore')->willReturn($pathInStore);
        $category->method('getStoreId')->willReturn(1);
        $resolver = $this->createStub(CategoryResolver::class);
        $resolver->method('resolve')->willReturn($category);

        $items = [];
        foreach ($values as $id => $value) {
            $item = $this->createStub(Category::class);
            $item->method('getData')->willReturnCallback(static fn (string $key): ?string => $key === CategoryAccent::ATTRIBUTE ? $value : null);
            $items[$id] = $item;
        }
        $collection = $this->createStub(Collection::class);
        $collection->method('setStoreId')->willReturnSelf();
        $collection->method('addIdFilter')->willReturnSelf();
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('getItemById')->willReturnCallback(static fn (int $id): ?Category => $items[$id] ?? null);
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        return new CategoryAccent($this->scopeConfig($depth), $resolver, $factory);
    }

    /**
     * @param string $depth
     * @return ScopeConfigInterface
     */
    private function scopeConfig(string $depth): ScopeConfigInterface
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($depth);

        return $scopeConfig;
    }

    private function product(): Product
    {
        return $this->createStub(Product::class);
    }
}
