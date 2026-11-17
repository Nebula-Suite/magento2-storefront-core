<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Block\Product\ListProduct;
use Magento\Catalog\Block\Product\ProductList\Toolbar as ToolbarBlock;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Framework\Escaper;
use Magento\Framework\View\LayoutInterface;
use Nebula\NftCore\Block\Assets;
use PHPUnit\Framework\TestCase;

/**
 * Free has no grid promo band or editorial tile: the theme layout binds neither view model nor
 * their child blocks, and the list template renders the cards alone without them.
 */
class ProductListFreeTest extends TestCase
{
    private const THEME = __DIR__ . '/../../../magento2-theme-frontend-nft/Magento_Catalog';

    public function testThemeLayoutLeavesTheGridSlotsOut(): void
    {
        $xml = (string) file_get_contents(self::THEME . '/layout/catalog_category_view.xml');

        $this->assertStringContainsString('name="category.products.list"', $xml);
        foreach (['grid_promo', 'grid_tile', 'nft.grid.promo', 'nft.grid.tile', 'Nebula\NftPro'] as $needle) {
            $this->assertStringNotContainsString($needle, $xml);
        }
    }

    public function testListTemplateNamesNoProClassInCode(): void
    {
        $code = preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(self::THEME . '/templates/product/list.phtml'));

        $this->assertStringNotContainsString('NftPro', (string) $code);
    }

    public function testListRendersCardsOnlyWithoutTheProViewModels(): void
    {
        $html = $this->render(12);

        $this->assertSame(12, substr_count($html, '<li>card-'));
        $this->assertStringNotContainsString('nft-grid-promo', $html);
        $this->assertStringNotContainsString('nft-grid-tile', $html);
    }

    /**
     * Render the list template for a first page with no grid_promo or grid_tile on the block.
     *
     * @param int $cards products on the page
     * @return string the rendered HTML
     */
    private function render(int $cards): string
    {
        $products = array_map(fn (): Product => $this->createStub(Product::class), range(1, $cards));
        $collection = $this->createStub(Collection::class);
        $collection->method('count')->willReturn($cards);
        $collection->method('getIterator')->willReturnCallback(fn () => new \ArrayIterator($products));

        // setProduct() and setCardIndex() are magic setters, so a stub cannot configure them.
        $item = new class {
            private int $index = 0;

            public function setProduct(Product $product): self
            {
                return $this;
            }

            public function setCardIndex(int $index): self
            {
                $this->index = $index;

                return $this;
            }

            public function toHtml(): string
            {
                return '<li>card-' . ($this->index + 1) . '</li>';
            }
        };

        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('createBlock')->willReturn($this->createStub(Assets::class));

        $block = $this->createStub(ListProduct::class);
        $block->method('getLoadedProductCollection')->willReturn($collection);
        $block->method('getChildBlock')->willReturnMap([['nft_product_list_item', $item]]);
        $block->method('getData')->willReturn(null);
        $block->method('getToolbarBlock')->willReturn($this->createStub(ToolbarBlock::class));
        $block->method('getLayout')->willReturn($layout);

        ob_start();
        try {
            (static function (ListProduct $block, Escaper $escaper): void {
                include self::THEME . '/templates/product/list.phtml';
            })($block, new Escaper());
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }
}
