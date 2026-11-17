<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute;
use Magento\Eav\Model\Entity\Attribute\Frontend\AbstractFrontend;
use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\NftCore\Model\Product\AttributeText;
use Nebula\NftCore\Model\Product\WeightFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * AttributeText::values(): select and multiselect labels, comma splitting and empty values.
 */
class AttributeTextTest extends TestCase
{
    private const OPTIONS = [
        ['value' => '', 'label' => ' '],
        ['value' => '1', 'label' => 'Red'],
        ['value' => '2', 'label' => 'Green'],
        ['value' => '3', 'label' => '<b>Blue</b>'],
        ['value' => [['value' => '9', 'label' => 'Grouped']], 'label' => 'Group'],
    ];

    public function testASelectResolvesItsOptionIdToTheStoreLabel(): void
    {
        $attribute = $this->attribute('select');

        $this->assertSame(['Green'], $this->text()->values($this->product('2'), $attribute));
    }

    public function testAMultiselectCommaStringGivesOneLabelPerId(): void
    {
        $attribute = $this->attribute('multiselect');

        $this->assertSame(['Red', 'Green'], $this->text()->values($this->product('1, 2'), $attribute));
    }

    public function testAMultiselectArrayGivesOneLabelPerId(): void
    {
        $attribute = $this->attribute('multiselect');

        $this->assertSame(['Green', 'Red'], $this->text()->values($this->product([2, '1']), $attribute));
    }

    public function testUnknownBlankAndGroupedOptionIdsAreLeftOut(): void
    {
        $attribute = $this->attribute('multiselect');

        $this->assertSame(['Red'], $this->text()->values($this->product('1,404,,9'), $attribute));
    }

    public function testOptionLabelsAreStrippedOfMarkup(): void
    {
        $attribute = $this->attribute('select');

        $this->assertSame(['Blue'], $this->text()->values($this->product('3'), $attribute));
    }

    public function testTheOptionListIsReadOnceForManyProducts(): void
    {
        $source = $this->createMock(AbstractSource::class);
        $source->expects($this->once())->method('getAllOptions')->willReturn(self::OPTIONS);
        $attribute = $this->attribute('select', $source);
        $text = $this->text();

        $text->values($this->product('1'), $attribute);

        $this->assertSame(['Green'], $text->values($this->product('2'), $attribute));
    }

    public function testASelectWithoutASourceFallsBackToTheFrontendValue(): void
    {
        $attribute = $this->attribute('select', null, false, 'Fallback, Value');

        $this->assertSame(['Fallback', 'Value'], $this->text()->values($this->product('2'), $attribute));
    }

    public function testATextValueSplitsOnCommasAndDropsBlankParts(): void
    {
        $attribute = $this->attribute('text', null, true, ' Cotton ,<i>Wool</i>,, ');

        $this->assertSame(['Cotton', 'Wool'], $this->text()->values($this->product('x'), $attribute));
    }

    public function testAFrontendArrayIsNotSplit(): void
    {
        $attribute = $this->attribute('text', null, true, ['One, Two', ' Three ']);

        $this->assertSame(['One, Two', 'Three'], $this->text()->values($this->product('x'), $attribute));
    }

    public function testAWeightAttributeReadsWithTheStoreWeightUnit(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn('kgs');
        $text = new AttributeText($this->createStub(EavConfig::class), new WeightFormatter($scopeConfig));
        $attribute = $this->attribute('weight');

        $this->assertSame('231 g', $text->text($this->product('0.231000'), $attribute));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function emptyRawValues(): array
    {
        return ['null' => [null], 'empty string' => [''], 'false' => [false]];
    }

    /**
     * @param mixed $raw
     */
    #[DataProvider('emptyRawValues')]
    public function testAnEmptyRawValueGivesNoValues(mixed $raw): void
    {
        $attribute = $this->attribute('multiselect');

        $this->assertSame([], $this->text()->values($this->product($raw), $attribute));
    }

    /**
     * @return AttributeText
     */
    private function text(): AttributeText
    {
        return new AttributeText($this->createStub(EavConfig::class), new WeightFormatter($this->createStub(ScopeConfigInterface::class)));
    }

    /**
     * @param string $input
     * @param AbstractSource|null $source
     * @param bool $usesSource
     * @param string|string[] $display
     * @return Attribute
     */
    private function attribute(
        string $input,
        ?AbstractSource $source = null,
        bool $usesSource = true,
        string|array $display = ''
    ): Attribute {
        if ($source === null) {
            $source = $this->createStub(AbstractSource::class);
            $source->method('getAllOptions')->willReturn(self::OPTIONS);
        }
        $frontend = $this->createStub(AbstractFrontend::class);
        $frontend->method('getValue')->willReturn($display);
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getAttributeCode')->willReturn('colour');
        $attribute->method('getFrontendInput')->willReturn($input);
        $attribute->method('usesSource')->willReturn($usesSource);
        $attribute->method('getSource')->willReturn($source);
        $attribute->method('getFrontend')->willReturn($frontend);

        return $attribute;
    }

    /**
     * @param mixed $raw
     * @return Product
     */
    private function product(mixed $raw): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturn($raw);

        return $product;
    }
}
