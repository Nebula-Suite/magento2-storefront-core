<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Module\Manager;
use Magento\Swatches\Model\Plugin\ProductImage;
use Nebula\NftCore\Model\Listing\FilterKey;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Which raw values core repaints (MySQL coercion of '056', '56abc', '56.9', arrays) is proven in the
 * browser against the real plugin; here, that the key is exactly the plugin's outcome, and that the
 * plain listing never reaches the product type or the plugin.
 */
final class FilterKeyTest extends TestCase
{
    public function testAPlainListingNeverTouchesTheProductTypeOrThePlugin(): void
    {
        $type = $this->createMock(Configurable::class);
        $type->expects(self::never())->method('getConfigurableAttributesAsArray');
        $plugin = $this->createMock(ProductImage::class);
        $plugin->expects(self::never())->method('beforeGetImage');
        $product = $this->configurable($type);

        self::assertSame('', $this->key(['id' => '12'], $plugin)->forProduct($product, $this->block()));
        self::assertSame('', $this->key(['id' => '12', 'p' => '2', 'product_list_order' => 'name'], $plugin)->forProduct($product, $this->block()));
    }

    public function testAQueryOnOtherAttributesDoesNotAskThePlugin(): void
    {
        $plugin = $this->createMock(ProductImage::class);
        $plugin->expects(self::never())->method('beforeGetImage');

        self::assertSame('', $this->key(['material' => '33', 'utm_source' => 'x'], $plugin)->forProduct($this->configurable(), $this->block()));
    }

    public function testAFilterCoreRepaintsKeysOnTheChildItResolved(): void
    {
        $product = $this->configurable();
        $child = $this->product(1234);
        $plugin = $this->createMock(ProductImage::class);
        $plugin->method('beforeGetImage')->willReturn([$child, 'category_page_grid', []]);

        self::assertSame('variant=1234', $this->key(['color' => '056'], $plugin)->forProduct($product, $this->block()));
    }

    public function testAFilterSetAsARouteParamBySeoUrlsIsSeenAsCoreSeesIt(): void
    {
        $plugin = $this->createMock(ProductImage::class);
        $plugin->method('beforeGetImage')->willReturn([$this->product(1234), 'category_page_grid', []]);
        $request = $this->createMock(Http::class);
        $request->method('getQuery')->willReturn(null);
        $request->method('getParams')->willReturn(['id' => '12', 'color' => '56']);

        self::assertSame('variant=1234', (new FilterKey($request, $this->modules(true), $plugin))->forProduct($this->configurable(), $this->block()));
    }

    public function testWithMagentoSwatchesDisabledNothingIsAskedAndNothingKeyed(): void
    {
        $plugin = $this->createMock(ProductImage::class);
        $plugin->expects(self::never())->method('beforeGetImage');
        $request = $this->createMock(Http::class);
        $request->method('getParams')->willReturn(['color' => '56']);

        self::assertSame('', (new FilterKey($request, $this->modules(false), $plugin))->forProduct($this->configurable(), $this->block()));
    }

    public function testAFilterCoreDoesNotRepaintSharesTheUnfilteredEntry(): void
    {
        $product = $this->configurable();
        $plugin = $this->createMock(ProductImage::class);
        $plugin->method('beforeGetImage')->willReturnCallback(static fn ($block, $p) => [$p, 'category_page_grid', []]);

        self::assertSame('', $this->key(['color' => '56.9'], $plugin)->forProduct($product, $this->block()));
    }

    public function testASimpleProductAndNoProductAddNothing(): void
    {
        $plugin = $this->createMock(ProductImage::class);
        $plugin->expects(self::never())->method('beforeGetImage');
        $simple = $this->createMock(Product::class);
        $simple->method('getTypeId')->willReturn('simple');

        self::assertSame('', $this->key(['color' => '56'], $plugin)->forProduct($simple, $this->block()));
        self::assertSame('', $this->key(['color' => '56'], $plugin)->forProduct(null, $this->block()));
    }

    /**
     * @param array<string, mixed> $params
     * @param ProductImage $plugin
     * @return FilterKey
     */
    private function key(array $params, ProductImage $plugin): FilterKey
    {
        $request = $this->createMock(Http::class);
        $request->method('getParams')->willReturn($params);

        return new FilterKey($request, $this->modules(true), $plugin);
    }

    private function modules(bool $swatches): Manager
    {
        $modules = $this->createMock(Manager::class);
        $modules->method('isEnabled')->willReturnCallback(static fn (string $m) => $m === 'Magento_Swatches' && $swatches);

        return $modules;
    }

    private function configurable(?Configurable $type = null): Product
    {
        if ($type === null) {
            $type = $this->createMock(Configurable::class);
            $type->method('getConfigurableAttributesAsArray')->willReturn([
                ['attribute_code' => 'color'],
                ['attribute_code' => 'size'],
            ]);
        }
        $product = $this->product(100);
        $product->method('getTypeId')->willReturn(Configurable::TYPE_CODE);
        $product->method('getTypeInstance')->willReturn($type);

        return $product;
    }

    private function product(int $id): Product&MockObject
    {
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn($id);

        return $product;
    }

    private function block(): AbstractProduct
    {
        return $this->createMock(AbstractProduct::class);
    }
}
