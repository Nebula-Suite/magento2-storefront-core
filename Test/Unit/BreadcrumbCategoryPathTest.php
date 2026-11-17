<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Helper\Data;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\NftCore\Model\Product\CategoryResolver;
use Nebula\NftCore\Plugin\Catalog\BreadcrumbCategoryPath;
use PHPUnit\Framework\TestCase;

/**
 * The product breadcrumb gains the resolved category's path only when the shop asks for it and the
 * visitor did not come through a category, and the product stays the last crumb.
 */
class BreadcrumbCategoryPathTest extends TestCase
{
    private const PRODUCT_ONLY = ['product' => ['label' => 'Screw Pack 01']];

    public function testItIsOffByDefault(): void
    {
        $config = simplexml_load_file(dirname(__DIR__, 2) . '/etc/config.xml');
        $this->assertNotFalse($config);
        $this->assertSame('0', (string) $config->default->nebula_nft->catalog->breadcrumb_category_path);
        $this->assertSame(self::PRODUCT_ONLY, $this->plugin(false)->afterGetBreadcrumbPath($this->helper(null), self::PRODUCT_ONLY));
    }

    public function testTheResolvedCategoryPathLeadsToTheProduct(): void
    {
        $result = $this->plugin(true)->afterGetBreadcrumbPath($this->helper(null), self::PRODUCT_ONLY);

        $this->assertSame(['category10', 'category11', 'category12', 'product'], array_keys($result));
        $this->assertSame(['label' => 'Hardware & Fasteners', 'link' => 'https://shop.test/hardware.html'], $result['category11']);
    }

    public function testACategoryInTheUrlKeepsMagentosPath(): void
    {
        $path = ['category5' => ['label' => 'Tools', 'link' => '']] + self::PRODUCT_ONLY;

        $this->assertSame($path, $this->plugin(true)->afterGetBreadcrumbPath($this->helper($this->createStub(Category::class)), $path));
    }

    public function testAProductWithoutAnActiveCategoryKeepsMagentosPath(): void
    {
        $this->assertSame(self::PRODUCT_ONLY, $this->plugin(true, false)->afterGetBreadcrumbPath($this->helper(null), self::PRODUCT_ONLY));
    }

    /**
     * @param bool $enabled shop switch
     * @param bool $resolves whether the product has a category on this store
     * @return BreadcrumbCategoryPath
     */
    private function plugin(bool $enabled, bool $resolves = true): BreadcrumbCategoryPath
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn($enabled);

        $resolver = $this->createStub(CategoryResolver::class);
        $resolver->method('resolve')->willReturn($resolves ? $this->screws() : null);

        return new BreadcrumbCategoryPath($config, $resolver);
    }

    /**
     * @param Category|null $current the category the visitor came through
     * @return Data
     */
    private function helper(?Category $current): Data
    {
        $helper = $this->createStub(Data::class);
        $helper->method('getProduct')->willReturn($this->createStub(Product::class));
        $helper->method('getCategory')->willReturn($current);

        return $helper;
    }

    /**
     * @return Category the deepest category, Screws, under Construction & DIY > Hardware & Fasteners
     */
    private function screws(): Category
    {
        $parents = [];
        foreach ([10 => 'Construction & DIY', 11 => 'Hardware & Fasteners', 12 => 'Screws'] as $id => $name) {
            $parent = $this->createStub(Category::class);
            $parent->method('getName')->willReturn($name);
            $parent->method('getUrl')->willReturn($id === 11 ? 'https://shop.test/hardware.html' : 'https://shop.test/' . $id . '.html');
            $parents[$id] = $parent;
        }

        $screws = $this->createStub(Category::class);
        $screws->method('getPathInStore')->willReturn('12,11,10');
        $screws->method('getParentCategories')->willReturn($parents);

        return $screws;
    }
}
