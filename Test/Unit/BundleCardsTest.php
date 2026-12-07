<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Bundle\Block\Catalog\Product\View\Type\Bundle as BundleBlock;
use Magento\Bundle\Block\Catalog\Product\View\Type\Bundle\Option as OptionBlock;
use Magento\Bundle\Model\Option;
use Magento\Catalog\Model\Product;
use Magento\CatalogInventory\Api\Data\StockItemInterface;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Nebula\NftCore\Model\QtyLeft;
use Nebula\NftCore\ViewModel\BundleData;
use Nebula\NftCore\ViewModel\ProductImage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The bundle configurator's picture cards: what each selection card says about price and stock.
 *
 * Prices come from the bundle block's own jsonConfig, where Magento has already applied the price
 * type and tax display; a card that recomputed them could show one price and charge another. The
 * stock line is words first, because a shopper must not need colour to see that a choice is out.
 */
class BundleCardsTest extends TestCase
{
    /** @var array<int, bool> selection id => whether the renderer block reports it selected */
    private array $selected = [];

    #[DataProvider('priceLabelProvider')]
    public function testAFixedBundleShowsTheDeltaAndADynamicOneTheFullPrice(float $amount, bool $fixed, string $expected): void
    {
        $this->assertSame($expected, $this->viewModel()->priceLabel($amount, $fixed));
    }

    /**
     * @return array<string, array{0: float, 1: bool, 2: string}>
     */
    public static function priceLabelProvider(): array
    {
        return [
            'dynamic' => [23.0, false, '$23.00'],
            'fixed surcharge' => [5.0, true, '+ $5.00'],
            'fixed discount' => [-2.0, true, '- $2.00'],
            'fixed, no change' => [0.0, true, 'Included'],
        ];
    }

    #[DataProvider('initialsProvider')]
    public function testAProductWithoutAPictureGetsItsInitials(string $name, string $expected): void
    {
        $this->assertSame($expected, $this->viewModel()->initials($name));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function initialsProvider(): array
    {
        return [
            'two words' => ['Sprite Foam Roller', 'SF'],
            'one word' => ['roller', 'R'],
            'hyphenated' => ['ptp-bundle-part', 'PB'],
            'empty' => ['', ''],
        ];
    }

    /** A decimal selection qty is shown as it is, not cut to a whole number. */
    public function testAnOptionWithoutNebulaAdminCarriesNoContent(): void
    {
        $option = new \Magento\Framework\DataObject(['option_id' => 5, 'title' => 'Frame']);
        $this->assertSame(['description' => '', 'image' => ''], $this->viewModel()->optionContent($option));
    }

    public function testAnOptionCarriesTheDescriptionAndPictureNebulaAdminFilledIn(): void
    {
        $option = new \Magento\Framework\DataObject([
            'nebula_description' => "  Solid oak.\nHand finished.  ",
            'nebula_image' => 'bundle/oak.jpg',
            'nebula_image_url' => 'https://shop.test/media/bundle/oak.jpg',
        ]);
        $this->assertSame(
            ['description' => "Solid oak.\nHand finished.", 'image' => 'https://shop.test/media/bundle/oak.jpg'],
            $this->viewModel()->optionContent($option)
        );
    }

    public function testAPictureUrlThatIsNotHttpIsDropped(): void
    {
        $option = new \Magento\Framework\DataObject(['nebula_image_url' => 'javascript:alert(1)']);
        $this->assertSame('', $this->viewModel()->optionContent($option)['image']);
    }

    public function testTheRuleNamesHowManyToPickAndWhetherItIsRequired(): void
    {
        $vm = $this->viewModel();
        $this->assertSame('required, pick one', $vm->optionRule('radio', true));
        $this->assertSame('optional, pick one', $vm->optionRule('select', false));
        $this->assertSame('required, pick at least one', $vm->optionRule('checkbox', true));
        $this->assertSame('optional, pick any', $vm->optionRule('multi', false));
    }

    public function testAQtyKeepsItsDecimalsAndDropsTrailingZeros(): void
    {
        $this->assertSame('1.5', $this->viewModel()->formatQty(1.5));
        $this->assertSame('2', $this->viewModel()->formatQty(2.0));
    }

    public function testEachCardCarriesItsPriceStockAndTierFromTheBlock(): void
    {
        $this->selected = [102 => true];
        $cards = $this->viewModel(threshold: 5)->cards($this->optionBlock([
            $this->selection(101, 'Stasis Ball 55 cm'),
            $this->selection(102, 'Stasis Ball 65 cm'),
            $this->selection(103, 'Stasis Ball 75 cm', salable: false),
        ]));

        $this->assertSame(['Included', '+ $4.00', '+ $9.00'], array_column($cards, 'price'));
        $this->assertSame(['In stock', 'Only 3 left', 'Out of stock'], array_column($cards, 'stock'));
        $this->assertSame(['in', 'low', 'out'], array_column($cards, 'stockState'));
        $this->assertSame([false, true, false], array_column($cards, 'selected'));
        $this->assertSame([true, true, false], array_column($cards, 'salable'));
        $this->assertSame('Buy 2 for $3.50 each', $cards[1]['tier']);
        $this->assertSame('', $cards[0]['tier']);
        $this->assertSame('SB', $cards[0]['initials']);
        $this->assertSame('', $cards[0]['image'], 'no picture on the product means the initials tile');
    }

    /** With the low-stock threshold off, a nearly sold out choice is simply in stock. */
    public function testNoThresholdMeansNoLowStockLine(): void
    {
        $cards = $this->viewModel(threshold: 0)->cards($this->optionBlock([$this->selection(102, 'Ball')]));

        $this->assertSame('In stock', $cards[0]['stock']);
    }

    /** A card with a picture gets a 1x and a 2x URL, so a Retina screen is not served an upscale. */
    public function testACardWithAPictureCarriesA1xAnd2xUrl(): void
    {
        $selection = $this->selection(101, 'Stasis Ball 55 cm');
        $selection->setData('thumbnail', '/s/b/ball.jpg');

        $cards = $this->viewModel()->cards($this->optionBlock([$selection]));

        $this->assertSame('https://cdn.test/bundle_option_card/s/b/ball.jpg', $cards[0]['image']);
        $this->assertSame('https://cdn.test/bundle_option_card_large/s/b/ball.jpg', $cards[0]['image2x']);
    }

    private function viewModel(float $threshold = 0): BundleData
    {
        $currency = $this->createStub(PriceCurrencyInterface::class);
        $currency->method('format')->willReturnCallback(
            static fn (float $amount): string => '$' . number_format($amount, 2, '.', '')
        );

        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn((string) $threshold);

        // The legacy stock item disagrees with what can be sold (MSI reservations, other sources):
        // the low-stock line must follow the salable qty, never the item's.
        $registry = $this->createStub(StockRegistryInterface::class);
        $registry->method('getStockItem')->willReturnCallback(function (int $id): StockItemInterface {
            $item = $this->createStub(StockItemInterface::class);
            $item->method('getQty')->willReturn(['101' => 2.0, '102' => 100.0, '103' => 0.0][(string) $id] ?? 0.0);
            $item->method('getManageStock')->willReturn(true);
            $item->method('getIsQtyDecimal')->willReturn(false);

            return $item;
        });

        $qtyLeft = $this->createStub(QtyLeft::class);
        $qtyLeft->method('get')->willReturnCallback(
            static fn (Product $p): ?float => ['101' => 100.0, '102' => 3.0, '103' => 0.0][(string) $p->getId()] ?? null
        );

        $image = $this->createStub(ProductImage::class);
        $image->method('url')->willReturnCallback(
            static fn (Product $p, string $id): string => 'https://cdn.test/' . $id . $p->getData('thumbnail')
        );

        return new BundleData($image, $registry, $config, $currency, $qtyLeft);
    }

    /**
     * @param list<Product> $selections
     */
    private function optionBlock(array $selections): OptionBlock
    {
        $option = (new \ReflectionClass(Option::class))->newInstanceWithoutConstructor();
        $option->setData(['id' => 7, 'selections' => $selections]);

        $typeBlock = $this->createStub(BundleBlock::class);
        $typeBlock->method('getJsonConfig')->willReturn((string) json_encode([
            'isFixedPrice' => true,
            'options' => [7 => ['selections' => [
                101 => ['prices' => ['finalPrice' => ['amount' => 0.0]]],
                102 => [
                    'prices' => ['finalPrice' => ['amount' => 4.0]],
                    'tierPrice' => [['price_qty' => 2, 'prices' => ['finalPrice' => ['amount' => 3.5]]]],
                ],
                103 => ['prices' => ['finalPrice' => ['amount' => 9.0]]],
            ]]],
        ]));

        $bundle = $this->createStub(Product::class);
        $bundle->method('getId')->willReturn(900);

        $isSelected = fn (Product $selection): bool => $this->selected[(int) $selection->getSelectionId()] ?? false;
        // The renderer's getOption() is a magic getter, which a stub cannot answer.
        $block = new class ($option, $typeBlock, $bundle, $isSelected) extends OptionBlock {
            public function __construct(
                private readonly Option $optionForTest,
                private readonly BundleBlock $parentForTest,
                private readonly Product $productForTest,
                private readonly \Closure $isSelectedForTest
            ) {
            }

            /**
             * @return Option
             */
            public function getOption()
            {
                return $this->optionForTest;
            }

            public function getParentBlock()
            {
                return $this->parentForTest;
            }

            public function getProduct()
            {
                return $this->productForTest;
            }

            public function isSelected($selection)
            {
                return ($this->isSelectedForTest)($selection);
            }
        };

        return $block;
    }

    private function selection(int $id, string $name, bool $salable = true): Product
    {
        // A real product holding real data, with only the stock verdict fixed: the getters under
        // test are magic, and a stub cannot answer a magic getter.
        $product = new class ($salable) extends Product {
            public function __construct(private readonly bool $salableForTest)
            {
            }

            public function isSaleable()
            {
                return $this->salableForTest;
            }
        };
        $product->setData(['entity_id' => $id, 'id' => $id, 'selection_id' => $id, 'name' => $name, 'selection_qty' => 1]);

        return $product;
    }
}
