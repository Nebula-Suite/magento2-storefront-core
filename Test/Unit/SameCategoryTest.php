<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Block\Product\Context;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Block\Product\ProductList\Related;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Category\Collection as CategoryCollection;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogInventory\Helper\Stock;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\NftCore\Block\Product\ProductList\SameCategory;
use Nebula\NftCore\Model\Product\CategoryResolver;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/_files/generated-code.php';

final class SameCategoryTest extends TestCase
{
    private const CONFIG_PATH = 'nebula_nft/catalog/same_category_strip';

    public function testFallbackModeHidesTheStripWhenTheRelatedBlockHasItems(): void
    {
        $collection = $this->collection();
        $collection->expects($this->never())->method('addCategoryFilter');
        $block = $this->block(
            $this->product(42, [7]),
            $this->category(7),
            $collection,
            null,
            [self::CONFIG_PATH => '2'],
            [$this->createStub(Product::class)]
        );

        $this->assertSame([], $block->getItems());
    }

    public function testFallbackModeShowsTheStripWhenTheRelatedBlockIsEmpty(): void
    {
        $collection = $this->collection();
        $collection->method('addCategoryFilter')->willReturnSelf();
        $collection->method('addIdFilter')->willReturnSelf();
        $block = $this->block($this->product(42, [7]), $this->category(7), $collection, null, [self::CONFIG_PATH => '2'], []);

        $this->assertSame($collection, $block->getItems());
    }

    public function testAlwaysModeIgnoresRelatedItems(): void
    {
        $collection = $this->collection();
        $collection->method('addCategoryFilter')->willReturnSelf();
        $collection->method('addIdFilter')->willReturnSelf();
        $block = $this->block(
            $this->product(42, [7]),
            $this->category(7),
            $collection,
            null,
            [self::CONFIG_PATH => '1'],
            [$this->createStub(Product::class)]
        );

        $this->assertSame($collection, $block->getItems());
    }

    public function testTheConfiguredLimitWinsOverTheLayoutLimit(): void
    {
        $block = $this->block($this->product(42, [7]), $this->category(7), $this->createStub(Collection::class));
        $this->assertSame(8, $block->getLimit());

        $block->setData('limit', 6);
        $this->assertSame(6, $block->getLimit());

        $block = $this->block(
            $this->product(42, [7]),
            $this->category(7),
            $this->createStub(Collection::class),
            null,
            ['nebula_nft/catalog/same_category_limit' => '4']
        );
        $block->setData('limit', 6);
        $this->assertSame(4, $block->getLimit());
    }

    public function testTheStripIsOffByDefaultAndGatedByItsConfigFlag(): void
    {
        $root = dirname(__DIR__, 2);
        $config = simplexml_load_file($root . '/etc/config.xml');
        $this->assertNotFalse($config);
        $this->assertSame('0', (string) $config->default->nebula_nft->catalog->same_category_strip);

        $layout = (string) file_get_contents($root . '/view/frontend/nft-layout/catalog_product_view.json');
        $this->assertStringContainsString('"ifconfig": "' . self::CONFIG_PATH . '"', $layout);
    }

    public function testTheCurrentCategoryIsUsedWhenTheProductIsInIt(): void
    {
        $current = $this->category(7);
        $block = $this->block($this->product(42, [3, 7]), $current, $this->createStub(Collection::class));

        $this->assertSame($current, $block->getCategory());
    }

    public function testTheCurrentProductIsExcludedFromTheStrip(): void
    {
        $collection = $this->collection();
        $collection->expects($this->once())->method('addIdFilter')->with([42], true)->willReturnSelf();
        $collection->expects($this->once())->method('addCategoryFilter')->with($this->isInstanceOf(Category::class))
            ->willReturnSelf();
        $block = $this->block($this->product(42, [7]), $this->category(7), $collection);

        $this->assertSame($collection, $block->getItems());
    }

    public function testEquallyDeepCategoriesAreBrokenByEntityId(): void
    {
        $deepest = $this->category(9, 'Shoes');
        $orders = [];
        $categories = $this->createStub(CategoryCollection::class);
        foreach (['setStoreId', 'addIdFilter', 'addAttributeToSelect', 'addIsActiveFilter', 'addPathsFilter', 'setPageSize'] as $method) {
            $categories->method($method)->willReturnSelf();
        }
        $categories->method('setOrder')->willReturnCallback(
            function (string $field, string $direction) use (&$orders, $categories) {
                $orders[] = [$field, $direction];

                return $categories;
            }
        );
        $categories->method('getFirstItem')->willReturn($deepest);
        $block = $this->block(
            $this->product(42, [9, 10]),
            $this->category(1),
            $this->createStub(Collection::class),
            $categories
        );

        $this->assertSame($deepest, $block->getCategory());
        $this->assertSame([['level', 'DESC'], ['entity_id', 'ASC']], $orders);
    }

    public function testTheHeadingPhraseAndItsCategoryNameStaySeparateForTheTemplateToTranslate(): void
    {
        $current = $this->category(7, 'Bags');
        $block = $this->block($this->product(42, [7]), $current, $this->createStub(Collection::class));

        $this->assertSame('More from %1', $block->getHeading());
        $this->assertSame(['Bags'], $block->getHeadingArguments());
    }

    public function testTheEyebrowAndCategoryLinkAreOffByDefault(): void
    {
        $block = $this->block($this->product(42, [7]), $this->category(7, 'Bags'), $this->createStub(Collection::class));

        $this->assertSame('', $block->getEyebrow());
        $this->assertNull($block->getCategoryLink());
    }

    public function testTheEyebrowAndCategoryLinkFollowTheStoreConfig(): void
    {
        $block = $this->block(
            $this->product(42, [7]),
            $this->category(7, 'Bags'),
            $this->createStub(Collection::class),
            null,
            ['nebula_nft/catalog/same_category_eyebrow' => 'Keep discovering', 'nebula_nft/catalog/same_category_link' => '1']
        );

        $this->assertSame('Keep discovering', $block->getEyebrow());
        $this->assertSame(
            ['url' => 'https://shop.test/bags.html', 'label' => 'Explore the collection'],
            $block->getCategoryLink()
        );
    }

    /**
     * @param int $id
     * @param int[] $categoryIds
     * @return Product
     */
    private function product(int $id, array $categoryIds): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn($id);
        $product->method('getCategoryIds')->willReturn($categoryIds);

        return $product;
    }

    /**
     * @param int $id
     * @param string $name
     * @return Category
     */
    private function category(int $id, string $name = ''): Category
    {
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn($id);
        $category->method('getName')->willReturn($name);
        $category->method('getUrl')->willReturn('https://shop.test/' . strtolower($name) . '.html');

        return $category;
    }

    /**
     * A product collection whose fluent calls all answer the collection itself.
     *
     * @return Collection&\PHPUnit\Framework\MockObject\MockObject
     */
    private function collection(): Collection
    {
        $collection = $this->createMock(Collection::class);
        foreach (
            [
                'addStoreFilter', 'setVisibility', 'addAttributeToSelect', 'addAttributeToSort', 'setPageSize',
                'setCurPage', 'addMinimalPrice', 'addFinalPrice', 'addTaxPercents', 'addUrlRewrite', 'load',
            ] as $method
        ) {
            $collection->method($method)->willReturnSelf();
        }
        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));

        return $collection;
    }

    /**
     * @param Product $product
     * @param Category $current
     * @param Collection $collection
     * @param CategoryCollection|null $categories
     * @param array<string, string> $config
     * @param Product[]|null $relatedItems items of the page's related block, null for no related block
     * @return SameCategory
     */
    private function block(
        Product $product,
        Category $current,
        Collection $collection,
        ?CategoryCollection $categories = null,
        array $config = [],
        ?array $relatedItems = null
    ): SameCategory {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): ?string => $config[$path] ?? null
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => (bool) ($config[$path] ?? false)
        );
        $layout = $this->createStub(LayoutInterface::class);
        if ($relatedItems !== null) {
            $related = $this->createStub(Related::class);
            $related->method('getItems')->willReturn($relatedItems);
            $layout->method('getBlock')->willReturnMap([['catalog.product.related', $related]]);
        } else {
            $layout->method('getBlock')->willReturn(false);
        }
        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturnMap([['current_category', $current]]);
        $context = $this->createStub(Context::class);
        $context->method('getCatalogConfig')->willReturn($this->createStub(CatalogConfig::class));
        $context->method('getScopeConfig')->willReturn($scopeConfig);
        $context->method('getLayout')->willReturn($layout);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $store = $this->createStub(\Magento\Store\Model\Store::class);
        $store->method('getId')->willReturn(1);
        $store->method('getRootCategoryId')->willReturn(2);
        $storeManager->method('getStore')->willReturn($store);
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $categoryFactory = $this->createStub(CategoryCollectionFactory::class);
        $categoryFactory->method('create')->willReturn($categories ?? $this->createStub(CategoryCollection::class));
        $visibility = $this->createStub(Visibility::class);
        $visibility->method('getVisibleInCatalogIds')->willReturn([2, 4]);

        return new SameCategory(
            $context,
            $factory,
            new CategoryResolver($registry, $storeManager, $categoryFactory),
            $visibility,
            $this->createStub(Stock::class),
            ['product' => $product]
        );
    }
}
