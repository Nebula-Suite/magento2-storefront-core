<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\Frontend\AbstractFrontend;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Product\AttributeText;
use Nebula\NftCore\Model\Product\WeightFormatter;
use Nebula\NftCore\Model\Product\HeadingProvider;
use Nebula\NftCore\ViewModel\ProductHeading;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * The brand line above the product name and the availability text. Free has no eyebrow source, badge or
 * key facts: the null heading provider keeps the brand line and the built-in facts.
 */
class ProductHeadingTest extends TestCase
{
    private const BRAND = 'nebula_nft/catalog/brand_line_attribute';
    private const ASIDE = 'nebula_nft/catalog/brand_line_aside';
    private const EYEBROW = 'nebula_nft/catalog/eyebrow_source';
    private const IN_STOCK = 'nebula_nft/catalog/in_stock_text';
    private const CARD_IN_STOCK = 'nebula_nft/catalog/show_card_in_stock_text';

    /** @var array<string, Attribute> */
    private array $attributes = [];

    public function testTheShippedDefaultsShowNoBrandLine(): void
    {
        $config = simplexml_load_file(dirname(__DIR__, 2) . '/etc/config.xml');
        $this->assertNotFalse($config);
        $catalog = $config->default->nebula_nft->catalog;

        $this->assertSame('', (string) $catalog->brand_line_attribute);
        $this->assertSame('', (string) $catalog->brand_line_aside);
        $this->assertSame('', (string) $catalog->in_stock_text);
        $this->assertSame('0', (string) $catalog->show_card_in_stock_text);
    }

    public function testFreeShowsTheBrandLineWhateverEyebrowIsStored(): void
    {
        $product = $this->product(['brand' => ['Brand', '41', 'Xanthelle']]);

        $this->assertSame('Xanthelle', $this->viewModel([self::BRAND => 'brand', self::EYEBROW => 'category'])->brand($product));
        $this->assertSame('Xanthelle', $this->viewModel([self::BRAND => 'brand', self::EYEBROW => 'none'])->brand($product));
    }

    public function testFreeHasNoEyebrowBadgeOrConfiguredFacts(): void
    {
        $product = $this->product(['pack_type' => ['Pack type', '3', 'Pack'], 'sku' => ['SKU', 'A1', 'A1']]);
        $viewModel = $this->viewModel([
            self::EYEBROW => 'category',
            'nebula_nft/catalog/eyebrow_badge_attribute' => 'pack_type',
            'nebula_nft/catalog/key_fact_attributes' => 'sku',
            'nebula_nft/catalog/key_fact_placement' => 'tiles',
        ]);

        $this->assertNull($viewModel->categoryEyebrow($product));
        $this->assertSame('', $viewModel->badge($product));
        $this->assertFalse($viewModel->hasConfiguredFacts());
        $this->assertFalse($viewModel->factsAsTiles());
        $this->assertSame([], $viewModel->facts($product));
        $this->assertSame([], $viewModel->tileFacts($product));
    }

    public function testNftCorePrefersTheFreeHeadingProvider(): void
    {
        $xml = (string) file_get_contents(dirname(__DIR__, 2) . '/etc/di.xml');

        $this->assertMatchesRegularExpression(
            '~<preference for="Nebula\\\\NftCore\\\\Model\\\\Product\\\\HeadingProviderInterface"\s+type="Nebula\\\\NftCore\\\\Model\\\\Product\\\\HeadingProvider"/>~',
            $xml
        );
    }

    public function testTheInStockTextIsTheTrimmedConfiguredValue(): void
    {
        $this->assertSame('', $this->viewModel([])->inStockText());
        $this->assertSame('', $this->viewModel([self::IN_STOCK => '  '])->inStockText());
        $this->assertSame('Available to order', $this->viewModel([self::IN_STOCK => ' Available to order '])->inStockText());
    }

    public function testCardsShowTheInStockTextOnlyWhenSwitchedOn(): void
    {
        $this->assertSame('', $this->viewModel([self::IN_STOCK => 'Available to order'])->cardInStockText());
        $this->assertSame('', $this->viewModel([self::IN_STOCK => 'Available to order', self::CARD_IN_STOCK => '0'])->cardInStockText());
        $this->assertSame('', $this->viewModel([self::CARD_IN_STOCK => '1'])->cardInStockText());
        $this->assertSame('Available to order', $this->viewModel([self::IN_STOCK => 'Available to order', self::CARD_IN_STOCK => '1'])->cardInStockText());
    }

    public function testTheBrandRowPairsTheAttributeLabelWithItsText(): void
    {
        $product = $this->product(['brand' => ['Brand', '41', 'Fixwell']]);

        $this->assertSame(['label' => 'Brand', 'value' => 'Fixwell'], $this->viewModel([self::BRAND => 'brand'])->brandRow($product));
    }

    public function testNoBrandRowWithoutAConfiguredAttributeOrAValue(): void
    {
        $product = $this->product(['brand' => ['Brand', '', null]]);

        $this->assertNull($this->viewModel([])->brandRow($product));
        $this->assertNull($this->viewModel([self::BRAND => 'brand'])->brandRow($product));
        $this->assertNull($this->viewModel([self::BRAND => 'no_such_code'])->brandRow($product));
    }

    public function testTheBrandLineShowsTheConfiguredAttributeAsText(): void
    {
        $product = $this->product(['brand' => ['Brand', '41', 'Xanthelle']]);

        $this->assertSame('Xanthelle', $this->viewModel([self::BRAND => 'brand'])->brand($product));
    }

    public function testNoBrandLineWithoutAConfiguredAttributeOrAValue(): void
    {
        $product = $this->product(['brand' => ['Brand', '', null]]);

        $this->assertSame('', $this->viewModel([])->brand($product));
        $this->assertSame('', $this->viewModel([self::BRAND => 'brand'])->brand($product));
        $this->assertSame('', $this->viewModel([self::BRAND => 'no_such_code'])->brand($product));
    }

    public function testTheBrandLineTextIsTheTrimmedConfiguredValue(): void
    {
        $this->assertSame('', $this->viewModel([])->brandAside());
        $this->assertSame('', $this->viewModel([self::ASIDE => '  '])->brandAside());
        $this->assertSame('Available to discover', $this->viewModel([self::ASIDE => ' Available to discover '])->brandAside());
    }

    /**
     * @param array<string, string> $config
     * @return ProductHeading
     */
    private function viewModel(array $config): ProductHeading
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope): ?string => $scope === ScopeInterface::SCOPE_STORE ? ($config[$path] ?? null) : null
        );
        $eavConfig = $this->createStub(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturnCallback(
            fn (string $entity, string $code): Attribute => $this->attributes[$code] ?? $this->createStub(Attribute::class)
        );

        return new ProductHeading($scopeConfig, new AttributeText($eavConfig, new WeightFormatter($scopeConfig)), new HeadingProvider());
    }

    /**
     * A product whose attributes are given as code => [label, raw value, frontend value].
     *
     * @param array<string, array{0: string, 1: string, 2: string|string[]|null}> $attributes
     * @param string $typeId
     * @param list<string> $superCodes Codes the product's type instance reports as super attributes.
     * @return Product&Stub
     */
    private function product(array $attributes, string $typeId = 'simple', array $superCodes = []): Product
    {
        foreach ($attributes as $code => [$label, , $display]) {
            $frontend = $this->createStub(AbstractFrontend::class);
            $frontend->method('getValue')->willReturn($display);
            $attribute = $this->createStub(Attribute::class);
            $attribute->method('getId')->willReturn(1);
            $attribute->method('getAttributeCode')->willReturn($code);
            $attribute->method('getStoreLabel')->willReturn($label);
            $attribute->method('getFrontend')->willReturn($frontend);
            $this->attributes[$code] = $attribute;
        }
        $type = $this->createStub(Configurable::class);
        $type->method('getUsedProductAttributes')->willReturn(
            array_map(fn (string $code): Attribute => $this->attributes[$code], $superCodes)
        );
        $product = $this->createStub(Product::class);
        $product->method('getTypeId')->willReturn($typeId);
        $product->method('getTypeInstance')->willReturn($type);
        $product->method('getData')->willReturnCallback(
            static fn (string $key) => $attributes[$key][1] ?? null
        );

        return $product;
    }
}
