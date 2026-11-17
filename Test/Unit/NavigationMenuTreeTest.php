<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Category\Collection;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Select;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\NftCore\ViewModel\Navigation;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The departments menu: a lone top-level category hands its place to its children.
 */
class NavigationMenuTreeTest extends TestCase
{
    private const STORE_ROOT_ID = 2;
    private const STORE_ROOT_LEVEL = 1;

    public function testALoneRootStepsInAndKeepsTheRequestedDepth(): void
    {
        $tree = $this->navigation([
            $this->category(10, self::STORE_ROOT_ID, 2, 'Shop'),
            $this->category(11, 10, 3, 'Tools'),
            $this->category(12, 10, 3, 'Paint'),
            $this->category(13, 11, 4, 'Drills'),
        ])->getMenuTree();

        $this->assertSame(['Tools', 'Paint'], array_column($tree, 'name'));
        $this->assertSame(['Drills'], array_column($tree[0]['children'], 'name'));
        $this->assertTrue($tree[0]['hasChildren']);
        $this->assertFalse($tree[1]['hasChildren']);
    }

    public function testALoneRootWithoutChildrenStaysAsTheOnlyEntry(): void
    {
        $tree = $this->navigation([$this->category(10, self::STORE_ROOT_ID, 2, 'Shop')])->getMenuTree();

        $this->assertSame(['Shop'], array_column($tree, 'name'));
    }

    public function testSeveralRootsAreLeftAsTheyAre(): void
    {
        $tree = $this->navigation([
            $this->category(10, self::STORE_ROOT_ID, 2, 'Tools'),
            $this->category(11, self::STORE_ROOT_ID, 2, 'Paint'),
            $this->category(12, 10, 3, 'Drills'),
        ])->getMenuTree();

        $this->assertSame(['Tools', 'Paint'], array_column($tree, 'name'));
        $this->assertSame(['Drills'], array_column($tree[0]['children'], 'name'));
    }

    public function testFallbackNodesCarryTheMenuManagerNodeShape(): void
    {
        $tree = $this->navigation([
            $this->category(10, self::STORE_ROOT_ID, 2, 'Tools', '/media/catalog/category/tools.jpg'),
            $this->category(11, self::STORE_ROOT_ID, 2, 'Paint'),
        ])->getMenuTree();

        foreach ($tree as $node) {
            foreach (['id', 'nebulaId', 'name', 'type', 'url', 'openInNew', 'cssClass', 'html', 'headerText', 'children', 'hasChildren'] as $key) {
                $this->assertArrayHasKey($key, $node);
            }
        }
        $this->assertSame('category', $tree[0]['type']);
        $this->assertSame('', $tree[0]['cssClass']);
        $this->assertFalse($tree[0]['openInNew']);
        $this->assertSame('/media/catalog/category/tools.jpg', $tree[0]['image']);
        $this->assertSame('', $tree[1]['image']);
    }

    public function testAnEmptyTreeStaysEmpty(): void
    {
        $this->assertSame([], $this->navigation([])->getMenuTree());
    }

    /**
     * @param list<DataObject> $categories
     */
    private function navigation(array $categories): Navigation
    {
        $store = $this->createStub(Store::class);
        $store->method('getRootCategoryId')->willReturn(self::STORE_ROOT_ID);
        $store->method('getId')->willReturn(1);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $root = new DataObject(['level' => self::STORE_ROOT_LEVEL, 'path' => '1/' . self::STORE_ROOT_ID]);
        $repository = $this->createStub(CategoryRepositoryInterface::class);
        $repository->method('get')->willReturn($root);

        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturnCallback(fn (): Collection => $this->collection($categories));

        return new Navigation($storeManager, $factory, $repository, $this->createStub(LoggerInterface::class));
    }

    /**
     * A category collection that honours the level ceiling the view model asks for.
     *
     * @param list<DataObject> $categories
     */
    private function collection(array $categories): Collection
    {
        $maxLevel = PHP_INT_MAX;
        $select = $this->createStub(Select::class);
        $select->method('order')->willReturnSelf();

        $collection = $this->createStub(Collection::class);
        foreach (['setStoreId', 'addAttributeToSelect', 'addPathFilter'] as $method) {
            $collection->method($method)->willReturnSelf();
        }
        $collection->method('addAttributeToFilter')->willReturnCallback(
            function (string $attribute, $condition) use (&$maxLevel, $collection) {
                if ($attribute === 'level') {
                    $maxLevel = $condition['lteq'];
                }

                return $collection;
            }
        );
        $collection->method('getSelect')->willReturn($select);
        $collection->method('getIterator')->willReturnCallback(
            function () use (&$maxLevel, $categories): \ArrayIterator {
                return new \ArrayIterator(array_filter(
                    $categories,
                    static fn (DataObject $category): bool => $category->getData('level') <= $maxLevel
                ));
            }
        );

        return $collection;
    }

    private function category(int $id, int $parentId, int $level, string $name, string $image = ''): DataObject
    {
        return new class (['id' => $id, 'parent_id' => $parentId, 'level' => $level, 'name' => $name, 'image' => $image]) extends DataObject {
            public function getImageUrl(): string
            {
                return (string) $this->getData('image');
            }

            public function getUrl(): string
            {
                return '/' . $this->getData('id');
            }
        };
    }
}
