<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Block\Product\View\Options as OptionsBlock;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Option;
use Magento\Catalog\Model\Product\Option\Type\Date as DateType;
use Magento\Catalog\Model\Product\Option\Value;
use Magento\Framework\DataObject;
use Magento\Framework\File\Size as FileSize;
use Magento\Framework\Locale\FormatInterface;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\Price\PriceInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Pricing\PriceInfo\Base as PriceInfo;
use Nebula\NftCore\ViewModel\CustomOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The product page's custom options: what each of the ten types renders from, and the price map
 * the live total sums.
 *
 * The amounts must come from the options block's own getJsonConfig(), because that is where Magento
 * applies tax display, currency conversion and percent prices; anything recomputed here would show
 * one price and charge another.
 */
class CustomOptionsTest extends TestCase
{
    private const JSON = [
        '1' => ['prices' => ['finalPrice' => ['amount' => 5.0]], 'type' => 'fixed'],
        '2' => [
            '21' => ['prices' => ['finalPrice' => ['amount' => 0.0]]],
            '22' => ['prices' => ['finalPrice' => ['amount' => 12.5]]],
        ],
        '3' => ['prices' => ['finalPrice' => ['amount' => -2.0]], 'type' => 'fixed'],
    ];

    public function testFixedAndPerValueAmountsComeFromTheBlocksJsonConfig(): void
    {
        $config = $this->viewModel()->config($this->block([$this->option(1, 'field')]));

        $this->assertSame(5.0, $config->prices->{'1'});
        $this->assertSame(0.0, $config->prices->{'2'}->{'21'});
        $this->assertSame(12.5, $config->prices->{'2'}->{'22'});
        $this->assertSame(-2.0, $config->prices->{'3'});
        $this->assertSame(40.0, $config->basePrice);
        $this->assertSame(2097152, $config->maxFileSize);
    }

    /**
     * Core prices every option on the regular price too (`oldPrice`), with tax display already
     * applied; Luma adds that one to the struck-through price. Carried verbatim, like finalPrice:
     * 10% of a regular 100 is 10 (12.1 shown including 21% tax) where the special-based one is 8.
     */
    public function testTheRegularPriceAmountsAreCarriedAsCoreGivesThem(): void
    {
        $json = [
            '4' => ['prices' => ['finalPrice' => ['amount' => 9.68], 'oldPrice' => ['amount' => 12.1]], 'type' => 'percent'],
            '5' => [
                '51' => ['prices' => ['finalPrice' => ['amount' => 3.0], 'oldPrice' => ['amount' => 3.0]]],
            ],
            '6' => ['prices' => ['finalPrice' => ['amount' => 2.0]], 'type' => 'fixed'],
        ];
        $config = $this->viewModel()->config($this->block([], [], $json));

        $this->assertSame(9.68, $config->prices->{'4'});
        $this->assertSame(12.1, $config->oldPrices->{'4'});
        $this->assertSame(3.0, $config->oldPrices->{'5'}->{'51'});
        $this->assertSame(2.0, $config->oldPrices->{'6'}, 'no oldPrice given: the final amount stands in');
    }

    /**
     * A JSON object, not an array, even when the ids run 1..n: a PHP list would encode as a JS
     * array, and `prices['1']` would then be the second option.
     */
    public function testThePriceMapEncodesAsAnObjectKeyedByOptionId(): void
    {
        $json = json_encode($this->viewModel()->config($this->block([])));

        $this->assertStringContainsString('"prices":{"1":5', (string) $json);
    }

    #[DataProvider('labelProvider')]
    public function testThePriceLabelShowsTheSignAndNothingWhenFree(float $amount, string $expected): void
    {
        $this->assertSame($expected, $this->viewModel()->priceLabel($amount));
    }

    /**
     * @return array<string, array{0: float, 1: string}>
     */
    public static function labelProvider(): array
    {
        return [
            'a surcharge' => [5.0, '+ €5.00'],
            'a discount' => [-2.0, '- €2.00'],
            'free' => [0.0, ''],
        ];
    }

    public function testASelectOptionListsItsValuesWithTheirOwnPrices(): void
    {
        $option = $this->option(2, 'drop_down', values: [21 => 'Small', 22 => 'Large']);

        $row = $this->viewModel()->options($this->block([$option]))[0];

        $this->assertSame('drop_down', $row['type']);
        $this->assertSame([
            ['id' => 21, 'title' => 'Small', 'price' => ''],
            ['id' => 22, 'title' => 'Large', 'price' => '+ €12.50'],
        ], $row['values']);
    }

    public function testATextOptionCarriesItsCharacterLimitAndPrice(): void
    {
        $row = $this->viewModel()->options($this->block([$this->option(1, 'area', required: true, data: ['max_characters' => 40])]))[0];

        $this->assertTrue($row['required']);
        $this->assertSame(40, $row['maxCharacters']);
        $this->assertSame('+ €5.00', $row['price']);
    }

    /** Merchants type the list as "jpg, PNG" or "jpg png"; the accept attribute needs clean parts. */
    public function testAFileOptionNormalisesItsExtensionsAndKeepsItsImageLimits(): void
    {
        $option = $this->option(3, 'file', data: ['file_extension' => ' jpg, PNG  gif', 'image_size_x' => 800, 'image_size_y' => 600]);

        $row = $this->viewModel()->options($this->block([$option]))[0];

        $this->assertSame(['jpg', 'png', 'gif'], $row['extensions']);
        $this->assertSame(800, $row['maxWidth']);
        $this->assertSame(600, $row['maxHeight']);
        $this->assertSame(2.0, $row['maxFileSizeMb']);
        $this->assertSame('- €2.00', $row['price']);
    }

    /**
     * @param array{0: bool, 1: bool} $expected hasDate, hasTime
     */
    #[DataProvider('dateTypeProvider')]
    public function testADateOptionAsksForTheRightParts(string $type, array $expected): void
    {
        $row = $this->viewModel()->options($this->block([$this->option(4, $type)]))[0];

        $this->assertSame($expected, [$row['hasDate'], $row['hasTime']]);
        $this->assertSame(['d', 'm', 'y'], $row['fieldsOrder']);
        $this->assertSame([2026, 2027, 2028], $row['years']);
        $this->assertTrue($row['is24h']);
    }

    /**
     * @return array<string, array{0: string, 1: array{0: bool, 1: bool}}>
     */
    public static function dateTypeProvider(): array
    {
        return [
            'date' => ['date', [true, false]],
            'date and time' => ['date_time', [true, true]],
            'time' => ['time', [false, true]],
        ];
    }

    /** Editing a cart line shows what was chosen, so the preconfigured value rides along. */
    public function testTheCartLinesValueIsCarriedForEditing(): void
    {
        $block = $this->block([$this->option(1, 'field')], preconfigured: ['options' => ['1' => 'Ada']]);

        $this->assertSame('Ada', $this->viewModel()->options($block)[0]['value']);
    }

    private function viewModel(): CustomOptions
    {
        $format = $this->createStub(FormatInterface::class);
        $format->method('getPriceFormat')->willReturn(['pattern' => '€%s', 'requiredPrecision' => 2]);

        $currency = $this->createStub(PriceCurrencyInterface::class);
        $currency->method('format')->willReturnCallback(
            static fn (float $amount): string => '€' . number_format($amount, 2, '.', '')
        );

        $date = $this->createStub(DateType::class);
        $date->method('getConfigData')->willReturnMap([['date_fields_order', 'd,m,y']]);
        $date->method('getYearStart')->willReturn('2026');
        $date->method('getYearEnd')->willReturn('2028');
        $date->method('is24hTimeFormat')->willReturn(true);

        $size = $this->createStub(FileSize::class);
        $size->method('getMaxFileSize')->willReturn(2097152);
        $size->method('getMaxFileSizeInMb')->willReturn(2.0);

        return new CustomOptions($format, $currency, $date, $size);
    }

    /**
     * @param list<Option> $options
     * @param array<string, mixed> $preconfigured
     * @param array<int|string, mixed>|null $json the block's getJsonConfig, decoded (default: self::JSON)
     */
    private function block(array $options, array $preconfigured = [], ?array $json = null): OptionsBlock
    {
        $amount = $this->createStub(AmountInterface::class);
        $amount->method('getValue')->willReturn(40.0);
        $price = $this->createStub(PriceInterface::class);
        $price->method('getAmount')->willReturn($amount);
        $priceInfo = $this->createStub(PriceInfo::class);
        $priceInfo->method('getPrice')->willReturn($price);

        $product = $this->createStub(Product::class);
        $product->method('getPriceInfo')->willReturn($priceInfo);
        $product->method('getPreconfiguredValues')->willReturn(new DataObject($preconfigured));

        $block = $this->createStub(OptionsBlock::class);
        $block->method('getJsonConfig')->willReturn((string) json_encode($json ?? self::JSON));
        $block->method('getOptions')->willReturn($options);
        $block->method('getProduct')->willReturn($product);

        return $block;
    }

    /**
     * An option model holding real data, so its getters answer from what the test set.
     *
     * @param array<int, string> $values value id => title
     * @param array<string, mixed> $data
     */
    private function option(int $id, string $type, bool $required = false, array $values = [], array $data = []): Option
    {
        $option = (new \ReflectionClass(Option::class))->newInstanceWithoutConstructor();
        $option->setData($data + ['id' => $id, 'option_id' => $id, 'type' => $type, 'title' => 'Option ' . $id, 'is_require' => $required]);

        $valueModels = [];
        foreach ($values as $valueId => $title) {
            $value = (new \ReflectionClass(Value::class))->newInstanceWithoutConstructor();
            $value->setData(['option_type_id' => $valueId, 'title' => $title]);
            $valueModels[$valueId] = $value;
        }
        if ($valueModels) {
            $option->setValues($valueModels);
        }

        return $option;
    }
}
