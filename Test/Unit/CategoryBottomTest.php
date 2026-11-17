<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Catalog\Model\ResourceModel\Category\Collection;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\NftCore\ViewModel\CategoryBottom;
use PHPUnit\Framework\TestCase;

/**
 * The category bottom block: off unless the shop or a category names a block, the nearest
 * category value wins so subcategories follow their department, and NONE hides it.
 */
class CategoryBottomTest extends TestCase
{
    public function testTheBlockIsOffByDefault(): void
    {
        $config = simplexml_load_file(dirname(__DIR__, 2) . '/etc/config.xml');
        $this->assertNotFalse($config);

        $this->assertSame('', (string) $config->default->nebula_nft->catalog->bottom_block);
        $this->assertNull(CategoryBottom::resolve([], ''));
        $this->assertNull(CategoryBottom::resolve(['', ''], ' '));
    }

    public function testTheShopSettingAppliesWhenNoCategoryOverrides(): void
    {
        $this->assertSame('notebook', CategoryBottom::resolve(['', ''], ' notebook '));
        $this->assertNull(CategoryBottom::resolve([], CategoryBottom::NONE));
    }

    public function testTheNearestCategoryValueWins(): void
    {
        $this->assertSame('materials', CategoryBottom::resolve(['', ' materials ', 'garden'], 'notebook'));
        $this->assertSame('cement', CategoryBottom::resolve(['cement', 'materials'], 'notebook'));
    }

    public function testNoneHidesTheBlockForTheCategoryAndItsChildren(): void
    {
        $this->assertNull(CategoryBottom::resolve([CategoryBottom::NONE], 'notebook'));
        $this->assertNull(CategoryBottom::resolve(['', CategoryBottom::NONE, 'garden'], 'notebook'));
    }

    public function testASubcategoryFollowsItsParent(): void
    {
        $viewModel = $this->viewModel(['1/2/10/11', [10 => 'materials', 11 => '']]);

        $this->assertSame('materials', $viewModel->identifier());
    }

    public function testThePageIsTaggedWithTheCategoryPath(): void
    {
        $this->assertSame(['cat_c_1', 'cat_c_2', 'cat_c_10', 'cat_c_11'], $this->viewModel(['1/2/10/11', []])->categoryIdentities());
        $this->assertSame([], $this->viewModel(null)->categoryIdentities());
    }

    public function testWithoutACategoryTheShopSettingApplies(): void
    {
        $this->assertSame('notebook', $this->viewModel(null)->identifier());
    }

    /**
     * @param array{0: string, 1: array<int, string>}|null $category path and value per category id
     * @return CategoryBottom
     */
    private function viewModel(?array $category): CategoryBottom
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn('notebook');

        $current = $this->createStub(Category::class);
        $layer = $this->createStub(Layer::class);
        $layer->method('getCurrentCategory')->willReturn($current);
        $resolver = $this->createStub(Resolver::class);
        $resolver->method('get')->willReturn($layer);

        $collectionFactory = $this->createStub(CollectionFactory::class);
        if ($category === null) {
            $current->method('getId')->willReturn(null);

            return new CategoryBottom($config, $resolver, $collectionFactory);
        }

        [$path, $values] = $category;
        $current->method('getId')->willReturn((int) basename($path));
        $current->method('getPathIds')->willReturn(explode('/', $path));

        $items = [];
        foreach ($values as $id => $value) {
            $item = $this->createStub(Category::class);
            $item->method('getData')->willReturn($value);
            $items[$id] = $item;
        }
        $collection = $this->createStub(Collection::class);
        $collection->method('setStoreId')->willReturnSelf();
        $collection->method('addIdFilter')->willReturnSelf();
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('getItemById')->willReturnCallback(static fn ($id) => $items[$id] ?? null);
        $collectionFactory->method('create')->willReturn($collection);

        return new CategoryBottom($config, $resolver, $collectionFactory);
    }
}
