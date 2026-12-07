<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Swatches\Helper\Data as SwatchHelper;
use Magento\Swatches\Helper\Media as SwatchMedia;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\ViewModel\ListingSwatches;
use Nebula\NftCore\ViewModel\ProductImage;

/**
 * The two view models a product card leans on, and both exist for the same reason: **a card is not
 * a product block.** The listing renders items through a partial, not through
 * `Magento\Catalog\Block\Product\ListProduct`'s per-item block, so the template has no `getImage()`
 * and no swatch renderer. These two supply what the block would have.
 *
 * What they must not do is render something *plausible but wrong*, because nothing downstream can
 * tell:
 *
 * - `ProductImage` passes a role straight through to the image helper. A wrong role produces a
 *   real URL at the wrong size — a thumbnail stretched across a card, or a full-size image behind
 *   a 100px box — and no error anywhere. So the assertion is on the arguments.
 * - `ListingSwatches` reads two sources that agree only by convention: the swatch metadata, keyed
 *   by attribute id, and the configurable type's used options. An attribute missing from the first
 *   is skipped rather than rendered as a bare dropdown, and an option missing from the second's
 *   swatch rows falls back to its label rather than to an empty chip. Both are silent on a page.
 *
 * `swatchValue` for an image swatch is the one that fails loudly enough to notice — an empty value
 * would become `background-image: url('')`, a request for the current page — which is why the
 * empty case has its own test.
 */
final class ProductCardTest extends TestCase
{
    // ── ProductImage ─────────────────────────────────────────────────────────────────────────

    public function testProductImagePassesTheRoleThroughUntouched(): void
    {
        $product = $this->createStub(Product::class);

        // The role is the whole argument. It names an entry in the theme's view.xml, and asking
        // for one the theme does not define gets the helper's fallback size rather than an error.
        $helper = $this->createMock(ImageHelper::class);
        $helper->expects($this->once())
            ->method('init')
            ->with($product, 'cart_page_product_thumbnail')
            ->willReturnSelf();
        $helper->method('getUrl')->willReturn('https://cdn.test/cart/thumb.jpg');

        $this->assertSame(
            'https://cdn.test/cart/thumb.jpg',
            (new ProductImage($helper, $this->createStub(ProductResource::class)))->url($product, 'cart_page_product_thumbnail')
        );
    }

    public function testProductImageDoesNotSetAnImageFileSoTheProductsOwnRoleValueIsUsed(): void
    {
        // Deliberate: `init()` already resolves the file from the product's own attribute for that
        // role. Calling setImageFile() here would pin every card to one file, which is the bug
        // this assertion exists to keep out rather than a behaviour worth having.
        $helper = $this->createMock(ImageHelper::class);
        $helper->method('init')->willReturnSelf();
        $helper->expects($this->never())->method('setImageFile');
        $helper->method('getUrl')->willReturn('https://cdn.test/x.jpg');

        (new ProductImage($helper, $this->createStub(ProductResource::class)))->url($this->createStub(Product::class), 'category_page_grid');
    }

    /**
     * @param string|null $own small_image already on the item
     * @param array<string, mixed>|false $raw what the resource returns
     * @return array{0: Product, 1: ImageHelper}
     */
    private function groupedItem(?string $own, array|false $raw, bool $expectLookup): array
    {
        $data = ['small_image' => $own];
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn(7);
        $product->method('getStoreId')->willReturn(1);
        $product->method('getData')->willReturnCallback(fn (string $k) => $data[$k] ?? null);
        $product->method('setData')->willReturnCallback(
            function (string $k, mixed $v) use (&$data, $product) {
                $data[$k] = $v;
                return $product;
            }
        );

        $resource = $this->createMock(ProductResource::class);
        $resource->expects($expectLookup ? $this->once() : $this->never())
            ->method('getAttributeRawValue')
            ->with(7, ['small_image', 'thumbnail'], 1)
            ->willReturn($raw);

        $helper = $this->createMock(ImageHelper::class);
        $helper->method('init')->willReturnSelf();
        $helper->method('getUrl')->willReturnCallback(function () use (&$data) {
            return 'https://cdn.test/' . ($data['small_image'] ?: 'placeholder');
        });

        $this->vm = new ProductImage($helper, $resource);

        return [$product, $helper];
    }

    private ProductImage $vm;

    public function testGroupedItemKeepsItsOwnSmallImageWithoutAQuery(): void
    {
        [$product] = $this->groupedItem('/a/own.jpg', [], false);

        $this->assertSame('https://cdn.test//a/own.jpg', $this->vm->urlWithImageAttributes($product, 'x'));
    }

    public function testGroupedItemFetchesSmallImageWhenAbsent(): void
    {
        [$product] = $this->groupedItem(null, ['small_image' => '/a/fetched.jpg', 'thumbnail' => '/a/t.jpg'], true);

        $this->assertSame('https://cdn.test//a/fetched.jpg', $this->vm->urlWithImageAttributes($product, 'x'));
    }

    public function testGroupedItemFallsBackToTheThumbnail(): void
    {
        [$product] = $this->groupedItem(null, ['small_image' => 'no_selection', 'thumbnail' => '/a/t.jpg'], true);

        $this->assertSame('https://cdn.test//a/t.jpg', $this->vm->urlWithImageAttributes($product, 'x'));
    }

    public function testGroupedItemWithNoImageGetsThePlaceholder(): void
    {
        [$product] = $this->groupedItem(null, false, true);
        $this->assertSame('https://cdn.test/placeholder', $this->vm->urlWithImageAttributes($product, 'x'));

        [$product] = $this->groupedItem('', ['small_image' => '', 'thumbnail' => 'no_selection'], true);
        $this->assertSame('https://cdn.test/placeholder', $this->vm->urlWithImageAttributes($product, 'x'));
    }

    // ── ListingSwatches ──────────────────────────────────────────────────────────────────────

    public function testASimpleProductIsNotEvenAskedAboutItsSwatches(): void
    {
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn('simple');

        $swatchHelper = $this->createMock(SwatchHelper::class);
        $swatchHelper->expects($this->never())->method('getSwatchAttributesAsArray');

        $swatches = new ListingSwatches($swatchHelper, $this->createStub(SwatchMedia::class));

        $this->assertSame([], $swatches->forProduct($product));
    }

    public function testAColourSwatchCarriesTheHexTheAdminConfigured(): void
    {
        $result = $this->swatchesFor(
            swatchMeta: [93 => ['swatch_input_type' => 'visual']],
            used: [[
                'attribute_id' => 93,
                'attribute_code' => 'color',
                'store_label' => 'Colour',
                'frontend_label' => 'Color',
                'values' => [['value_index' => 10, 'store_label' => 'Blue']],
            ]],
            swatchRows: [10 => ['type' => '1', 'value' => '#2244cc']]
        );

        $this->assertSame([[
            'code' => 'color',
            'label' => 'Colour',
            'options' => [['label' => 'Blue', 'swatchType' => 'color', 'swatchValue' => '#2244cc']],
        ]], $result, 'store_label wins over frontend_label — a card shows what this store view calls it');
    }

    public function testAnImageSwatchIsResolvedToAMediaUrlAndAnEmptyOneStaysEmpty(): void
    {
        $result = $this->swatchesFor(
            swatchMeta: [93 => ['swatch_input_type' => 'visual']],
            used: [[
                'attribute_id' => 93,
                'attribute_code' => 'color',
                'frontend_label' => 'Color',
                'values' => [
                    ['value_index' => 10, 'label' => 'Denim'],
                    ['value_index' => 11, 'label' => 'Unset'],
                ],
            ]],
            swatchRows: [
                10 => ['type' => '2', 'value' => '/d/e/denim.png'],
                11 => ['type' => '2', 'value' => ''],
            ],
            swatchImageUrl: 'https://cdn.test/media/swatch/d/e/denim.png'
        );

        $this->assertSame('image', $result[0]['options'][0]['swatchType']);
        $this->assertSame('https://cdn.test/media/swatch/d/e/denim.png', $result[0]['options'][0]['swatchValue']);
        $this->assertSame(
            '',
            $result[0]['options'][1]['swatchValue'],
            "an image swatch with no file must not become url(''), which re-requests the page"
        );
        $this->assertSame('Color', $result[0]['label'], 'no store_label, so the frontend one stands in');
    }

    public function testATextSwatchIsIncludedAndFallsBackToItsOptionLabel(): void
    {
        // The class docblock used to say text swatches were skipped. They are not, and the theme's
        // swatch-group partial renders `swatchType === 'text'` explicitly — so a card shows sizes
        // as text chips. This is the test that holds the two to each other.
        $result = $this->swatchesFor(
            swatchMeta: [141 => ['swatch_input_type' => 'text']],
            used: [[
                'attribute_id' => 141,
                'attribute_code' => 'size',
                'store_label' => 'Size',
                'values' => [
                    ['value_index' => 20, 'store_label' => 'Medium'],
                    ['value_index' => 21, 'store_label' => 'Large'],
                ],
            ]],
            swatchRows: [
                20 => ['type' => '0', 'value' => 'M'],
                21 => ['type' => '0', 'value' => ''],
            ]
        );

        $this->assertSame(
            [
                ['label' => 'Medium', 'swatchType' => 'text', 'swatchValue' => 'M'],
                ['label' => 'Large', 'swatchType' => 'text', 'swatchValue' => 'Large'],
            ],
            $result[0]['options'],
            'the configured short text when there is one, the option label when there is not'
        );
    }

    public function testAnOptionWithNoSwatchRowAtAllIsRenderedAsItsLabelRatherThanAsNothing(): void
    {
        // getSwatchesByOptionsId answers for the options it knows. One it does not know reaches
        // the null branch, and the card shows the option's name — which is the honest degradation,
        // and the reason the `?? null` is not an oversight.
        $result = $this->swatchesFor(
            swatchMeta: [93 => ['swatch_input_type' => 'visual']],
            used: [[
                'attribute_id' => 93,
                'attribute_code' => 'color',
                'frontend_label' => 'Color',
                'values' => [['value_index' => 99, 'label' => 'Aubergine']],
            ]],
            swatchRows: []
        );

        $this->assertSame(
            [['label' => 'Aubergine', 'swatchType' => 'text', 'swatchValue' => 'Aubergine']],
            $result[0]['options']
        );
    }

    public function testAnAttributeThatIsNotASwatchIsSkippedRatherThanRenderedAsAChip(): void
    {
        // A configurable can be built on a plain dropdown attribute (material, style). Those have
        // no swatch metadata, and rendering them as chips would put unlabelled empty squares on
        // the card. Two ways in: no metadata row at all, and a row with another input type.
        $result = $this->swatchesFor(
            swatchMeta: [200 => ['swatch_input_type' => 'dropdown']],
            used: [
                [
                    'attribute_id' => 200,
                    'attribute_code' => 'material',
                    'frontend_label' => 'Material',
                    'values' => [['value_index' => 30, 'label' => 'Cotton']],
                ],
                [
                    'attribute_id' => 201,
                    'attribute_code' => 'style',
                    'frontend_label' => 'Style',
                    'values' => [['value_index' => 31, 'label' => 'Casual']],
                ],
            ],
            swatchRows: [30 => ['type' => '1', 'value' => '#fff'], 31 => ['type' => '1', 'value' => '#000']]
        );

        $this->assertSame([], $result);
    }

    public function testAnAttributeWithNoOptionsIsLeftOutInsteadOfShippingAnEmptyGroup(): void
    {
        $result = $this->swatchesFor(
            swatchMeta: [93 => ['swatch_input_type' => 'visual']],
            used: [[
                'attribute_id' => 93,
                'attribute_code' => 'color',
                'frontend_label' => 'Color',
                'values' => [],
            ]],
            swatchRows: []
        );

        $this->assertSame([], $result, 'a group with no chips is a label and a gap on the card');
    }

    // ── Doubles ──────────────────────────────────────────────────────────────────────────────

    /**
     * @param array<int, array<string, string>> $swatchMeta keyed by attribute id
     * @param array<int, array<string, mixed>> $used what the configurable type reports as in use
     * @param array<int, array<string, string>> $swatchRows keyed by option id
     *
     * @return array<int, array<string, mixed>>
     */
    private function swatchesFor(
        array $swatchMeta,
        array $used,
        array $swatchRows,
        string $swatchImageUrl = ''
    ): array {
        $type = $this->createStub(Configurable::class);
        $type->method('getConfigurableAttributesAsArray')->willReturn($used);

        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn('configurable');
        $product->method('getTypeInstance')->willReturn($type);

        $swatchHelper = $this->createStub(SwatchHelper::class);
        $swatchHelper->method('getSwatchAttributesAsArray')->willReturn($swatchMeta);
        $swatchHelper->method('getSwatchesByOptionsId')->willReturn($swatchRows);

        $swatchMedia = $this->createStub(SwatchMedia::class);
        $swatchMedia->method('getSwatchAttributeImage')->willReturn($swatchImageUrl);

        return (new ListingSwatches($swatchHelper, $swatchMedia))->forProduct($product);
    }
}
