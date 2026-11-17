<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Config as CatalogConfig;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\Frontend\AbstractFrontend;
use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Card\CardFieldProviderInterface;
use Nebula\NftCore\Model\Product\AttributeText;
use Nebula\NftCore\Model\Product\WeightFormatter;
use Nebula\NftCore\Plugin\Catalog\CardFieldAttributes;
use Nebula\NftCore\ViewModel\CardFields;
use PHPUnit\Framework\TestCase;

/**
 * The optional size and badge fields on a product card, the provider pool that fills the brand and chips, and the
 * listing collection that has to select their attributes. Off by default: an empty config adds no attribute and
 * renders nothing. Free registers no provider, so it never shows a brand line or chips.
 */
final class CardFieldsTest extends TestCase
{
    private const BRAND = 'nebula_nft/catalog/brand_line_attribute';
    private const SIZE = 'nebula_nft/catalog/card_size_attribute';
    private const BADGE = 'nebula_nft/catalog/card_badge_attribute';

    /** @var array<string, Attribute> */
    private array $attributes = [];

    public function testTheShippedDefaultsShowNothingOnCards(): void
    {
        $config = simplexml_load_file(dirname(__DIR__, 2) . '/etc/config.xml');
        $this->assertNotFalse($config);
        $catalog = $config->default->nebula_nft->catalog;

        $this->assertSame('', (string) $catalog->card_size_attribute);
        $this->assertSame('', (string) $catalog->card_badge_attribute);
    }

    public function testTheAdminFieldsAreStoreViewScoped(): void
    {
        $system = simplexml_load_file(dirname(__DIR__, 2) . '/etc/adminhtml/system.xml');
        $this->assertNotFalse($system);

        foreach (['card_size_attribute', 'card_badge_attribute'] as $id) {
            $field = $system->xpath("//group[@id='catalog']/field[@id='$id']")[0] ?? null;
            $this->assertNotNull($field, $id);
            $this->assertSame('1', (string) $field['showInStore'], $id);
        }
    }

    public function testFreeShipsNoBrandOrChipFields(): void
    {
        $system = simplexml_load_file(dirname(__DIR__, 2) . '/etc/adminhtml/system.xml');
        $this->assertNotFalse($system);

        foreach (['show_card_brand', 'card_chip_attributes'] as $id) {
            $this->assertSame([], $system->xpath("//field[@id='$id']"), $id);
        }
    }

    public function testProvidersFillTheBrandAndChipsButNoOtherField(): void
    {
        $this->defineAttributes();
        $chip = ['code' => 'skin_type', 'label' => 'Skin Type', 'value' => 'Oily'];
        $cardFields = $this->cardFields([self::SIZE => 'volume'], [
            'brand' => $this->provider(['brand'], ['brand' => 'Xanthelle', 'size' => ['label' => 'x', 'value' => 'y']], 'brand'),
            'chips' => $this->provider(['skin_type'], ['chips' => [$chip], 'badge' => 'Sale'], 'skin_type'),
        ]);

        $this->assertSame(
            ['brand' => 'Xanthelle', 'chips' => [$chip], 'size' => ['label' => 'Size', 'value' => '30 ml'], 'badge' => ''],
            $cardFields->forProduct($this->product(['volume' => '30 ml']))
        );
    }

    public function testAnEmptyConfigAddsNoAttributeAndRendersNothing(): void
    {
        $this->defineAttributes();
        $cardFields = $this->cardFields([self::BRAND => 'brand']);

        $this->assertSame([], $cardFields->attributeCodes());
        $this->assertSame(
            ['brand' => '', 'chips' => [], 'size' => ['label' => '', 'value' => ''], 'badge' => ''],
            $cardFields->forProduct($this->product(['brand' => '41', 'skin_type' => '7', 'edit' => '5']))
        );
        $this->assertSame(['sku', 'name'], $this->plugin($cardFields)->afterGetProductAttributes(
            $this->createStub(CatalogConfig::class),
            ['sku', 'name']
        ));
    }

    public function testTheSizeLineCarriesItsLabelForScreenReaders(): void
    {
        $this->defineAttributes();

        $this->assertSame(
            ['label' => 'Size', 'value' => '30 ml'],
            $this->cardFields([self::SIZE => 'volume'])->forProduct($this->product(['volume' => '30 ml']))['size']
        );
    }

    public function testTheBadgeShowsTheOptionLabelForADropdownAndTheRawValueOtherwise(): void
    {
        $this->defineAttributes();

        $this->assertSame('The field edit', $this->cardFields([self::BADGE => 'edit'])->forProduct($this->product(['edit' => '5']))['badge']);
        $this->assertSame('30 ml', $this->cardFields([self::BADGE => 'volume'])->forProduct($this->product(['volume' => '30 ml']))['badge']);
        $this->assertSame('', $this->cardFields([self::BADGE => 'edit'])->forProduct($this->product([]))['badge']);
        $this->assertSame('', $this->cardFields([self::BADGE => 'nope'])->badgeCode());
    }

    public function testTheListingCollectionSelectsEveryCardAttributeOnce(): void
    {
        $this->defineAttributes();
        $cardFields = $this->cardFields([self::SIZE => 'volume', self::BADGE => 'edit'], [
            'brand' => $this->provider(['brand'], [], 'brand'),
            'chips' => $this->provider(['skin_type', 'texture'], [], 'skin_type+texture'),
        ]);

        $this->assertSame(
            ['sku', 'brand', 'skin_type', 'texture', 'volume', 'edit'],
            $this->plugin($cardFields)->afterGetProductAttributes($this->createStub(CatalogConfig::class), ['sku', 'brand'])
        );
        $this->assertSame('brand,skin_type+texture,volume,edit', $cardFields->cacheKey());
    }

    /**
     * A provider that reads the given codes and fills the given fields for every product.
     *
     * @param list<string> $codes
     * @param array<string, mixed> $fields
     * @param string $cacheKey
     * @return CardFieldProviderInterface
     */
    private function provider(array $codes, array $fields, string $cacheKey): CardFieldProviderInterface
    {
        $provider = $this->createStub(CardFieldProviderInterface::class);
        $provider->method('attributeCodes')->willReturn($codes);
        $provider->method('fieldsFor')->willReturn($fields);
        $provider->method('cacheKey')->willReturn($cacheKey);

        return $provider;
    }

    /**
     * @param array<string, string|bool> $config
     * @param array<string, CardFieldProviderInterface> $providers
     * @return CardFields
     */
    private function cardFields(array $config, array $providers = []): CardFields
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope): mixed => $scope === ScopeInterface::SCOPE_STORE ? ($config[$path] ?? null) : null
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path, string $scope): bool => $scope === ScopeInterface::SCOPE_STORE && (bool) ($config[$path] ?? false)
        );
        $eavConfig = $this->createStub(EavConfig::class);
        $eavConfig->method('getAttribute')->willReturnCallback(
            fn (string $entity, string $code): Attribute => $this->attributes[$code] ?? $this->createStub(Attribute::class)
        );

        return new CardFields($scopeConfig, new AttributeText($eavConfig, new WeightFormatter($scopeConfig)), $providers);
    }

    /**
     * @param CardFields $cardFields
     * @return CardFieldAttributes
     */
    private function plugin(CardFields $cardFields): CardFieldAttributes
    {
        return new CardFieldAttributes($cardFields);
    }

    /**
     * Brand and edit are dropdowns (option id to label), skin type and texture multiselects, volume plain text.
     */
    private function defineAttributes(): void
    {
        $this->attribute('brand', 'Brand', 'select', ['41' => 'Xanthelle']);
        $this->attribute('skin_type', 'Skin Type', 'multiselect', ['7' => 'Oily', '8' => 'Combination']);
        $this->attribute('texture', 'Texture', 'multiselect', ['3' => 'Gel']);
        $this->attribute('volume', 'Size', 'text', []);
        $this->attribute('edit', 'Edit', 'select', ['5' => 'The field edit']);
    }

    /**
     * @param string $code
     * @param string $label
     * @param string $input
     * @param array<int|string, string> $options
     */
    private function attribute(string $code, string $label, string $input, array $options): void
    {
        $source = $this->createStub(AbstractSource::class);
        $source->method('getAllOptions')->willReturnCallback(static function () use ($options): array {
            return array_map(
                static fn (int|string $value, string $text): array => ['value' => (string) $value, 'label' => $text],
                array_keys($options),
                $options
            );
        });
        $frontend = $this->createStub(AbstractFrontend::class);
        $frontend->method('getValue')->willReturnCallback(
            static fn (Product $product): mixed => $product->getData($code)
        );
        $attribute = $this->createStub(Attribute::class);
        $attribute->method('getId')->willReturn(1);
        $attribute->method('getAttributeCode')->willReturn($code);
        $attribute->method('getStoreLabel')->willReturn($label);
        $attribute->method('getFrontendInput')->willReturn($input);
        $attribute->method('usesSource')->willReturn($options !== []);
        $attribute->method('getSource')->willReturn($source);
        $attribute->method('getFrontend')->willReturn($frontend);
        $this->attributes[$code] = $attribute;
    }

    /**
     * @param array<string, string> $data
     * @return Product
     */
    private function product(array $data): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturnCallback(static fn (string $key) => $data[$key] ?? null);

        return $product;
    }
}
