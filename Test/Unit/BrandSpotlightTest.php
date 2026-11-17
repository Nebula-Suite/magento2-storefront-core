<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Block\Product\Context;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Swatches\Helper\Data as SwatchHelper;
use Magento\Swatches\Helper\Media as SwatchMedia;
use Nebula\NftCore\Block\Product\BrandSpotlight;
use Nebula\NftCore\Model\Product\CategoryResolver;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/_files/generated-code.php';

final class BrandSpotlightTest extends TestCase
{
    public function testTheSpotlightIsOffByDefaultAndGatedByItsConfigFlag(): void
    {
        $root = dirname(__DIR__, 2);
        $config = simplexml_load_file($root . '/etc/config.xml');
        $this->assertNotFalse($config);
        $this->assertSame('0', (string) $config->default->nebula_nft->catalog->brand_spotlight);

        $layout = (string) file_get_contents($root . '/view/frontend/nft-layout/catalog_product_view.json');
        $this->assertStringContainsString('"ifconfig": "nebula_nft/catalog/brand_spotlight"', $layout);
    }

    public function testTheLinkFiltersTheCategoryByTheBrandOption(): void
    {
        $block = $this->block(['brand' => '212'], $this->category('https://shop.test/haircare/shampoo.html'));

        $this->assertSame('https://shop.test/haircare/shampoo.html?brand=212', $block->getLinkUrl());
    }

    public function testTheLinkAppendsToAnExistingQuery(): void
    {
        $block = $this->block(['brand' => '7'], $this->category('https://shop.test/c.html?___store=nl'));

        $this->assertSame('https://shop.test/c.html?___store=nl&brand=7', $block->getLinkUrl());
    }

    public function testNoLinkWithoutACategoryOrWithoutABrand(): void
    {
        $this->assertSame('', $this->block(['brand' => '7'], null)->getLinkUrl());
        $this->assertSame('', $this->block([], $this->category('https://shop.test/c.html'))->getLinkUrl());
    }

    public function testAnUnconfiguredRangeShowsNoRange(): void
    {
        $block = $this->block(['brand' => '7', 'range_collection' => '9'], null, '');

        $this->assertSame('', $block->getRangeLabel());
        $this->assertSame('Aurelis', $block->getBrandLabel());
    }

    /**
     * @param string $url
     * @return Category
     */
    private function category(string $url): Category
    {
        $category = $this->createStub(Category::class);
        $category->method('getUrl')->willReturn($url);

        return $category;
    }

    /**
     * @param array<string, string> $values attribute code to option id
     * @param Category|null $category
     * @param string $rangeCode
     * @return BrandSpotlight
     */
    private function block(array $values, ?Category $category, string $rangeCode = 'range_collection'): BrandSpotlight
    {
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturnCallback(fn ($key = '') => $values[$key] ?? null);
        $product->method('getAttributeText')->willReturnMap([['brand', 'Aurelis'], ['range_collection', 'Atelier']]);
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnMap([
            [BrandSpotlight::XML_PATH_BRAND_ATTRIBUTE, 'store', null, 'brand'],
            [BrandSpotlight::XML_PATH_RANGE_ATTRIBUTE, 'store', null, $rangeCode],
        ]);
        $context = $this->createStub(Context::class);
        $context->method('getScopeConfig')->willReturn($scopeConfig);
        $resolver = $this->createStub(CategoryResolver::class);
        $resolver->method('resolve')->willReturn($category);

        return new BrandSpotlight(
            $context,
            $resolver,
            $this->createStub(SwatchHelper::class),
            $this->createStub(SwatchMedia::class),
            ['product' => $product]
        );
    }
}
