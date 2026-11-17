<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Product;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Nebula\NftCore\Model\BundleLayout;
use Nebula\NftCore\Model\Config\Source\BundleLayout as ShopSource;
use Nebula\NftCore\Model\Product\Attribute\Source\BundleLayout as ProductSource;
use Nebula\NftCore\Setup\Patch\Data\AddBundleLayoutAttribute;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/_files/generated-code.php';

/**
 * The Free side of the bundle page layouts: layout A only, while the setting, the per-product
 * field and its attribute stay in Free. NFT Pro's resolver is tested in nft-pro.
 *
 * The attribute half guards the admin field: it must only appear on bundle products, be editable
 * per store view, and live in the existing Design group so a simple product never grows an empty
 * tab for it.
 */
class BundleLayoutTest extends TestCase
{
    // ── Free resolution ────────────────────────────────────────────────────────────────────────

    public function testFreeRendersLayoutAWhateverIsStored(): void
    {
        self::assertSame('a', (new BundleLayout())->forProduct($this->createStub(Product::class)));
    }

    // ── option sources ─────────────────────────────────────────────────────────────────────────

    public function testTheShopSettingOffersExactlyTheThreeLayouts(): void
    {
        self::assertSame(['a', 'b', 'c'], array_column((new ShopSource())->toOptionArray(), 'value'));
    }

    public function testTheProductFieldLeadsWithUseShopSetting(): void
    {
        $options = (new ProductSource(new ShopSource()))->getAllOptions();

        self::assertSame(['', 'a', 'b', 'c'], array_column($options, 'value'));
        self::assertSame('Use shop setting', (string) $options[0]['label']);
    }

    // ── the attribute ──────────────────────────────────────────────────────────────────────────

    public function testThePatchAddsAStoreViewAttributeForBundlesInTheDesignGroup(): void
    {
        $spec = null;
        $eav = $this->createMock(EavSetup::class);
        $eav->expects(self::once())->method('addAttribute')
            ->willReturnCallback(function (mixed $entity, string $code, array $attr) use (&$spec, $eav) {
                self::assertSame(Product::ENTITY, $entity);
                self::assertSame(BundleLayout::ATTRIBUTE, $code);
                $spec = $attr;
                return $eav;
            });

        $this->patch($eav)->apply();

        self::assertIsArray($spec);
        self::assertSame('bundle', $spec['apply_to']);
        self::assertSame(\Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface::SCOPE_STORE, $spec['global']);
        self::assertSame('Design', $spec['group']);
        self::assertSame('select', $spec['input']);
        self::assertSame('varchar', $spec['type']);
        self::assertSame(ProductSource::class, $spec['source']);
        self::assertFalse($spec['required']);
        self::assertSame('', $spec['default']);
    }

    public function testRevertingThePatchRemovesTheAttribute(): void
    {
        $eav = $this->createMock(EavSetup::class);
        $eav->expects(self::once())->method('removeAttribute')
            ->with(Product::ENTITY, BundleLayout::ATTRIBUTE);

        $this->patch($eav)->revert();
    }

    // ── helpers ────────────────────────────────────────────────────────────────────────────────

    private function patch(EavSetup $eav): AddBundleLayoutAttribute
    {
        $connection = $this->createStub(AdapterInterface::class);
        $setup = $this->createStub(ModuleDataSetupInterface::class);
        $setup->method('getConnection')->willReturn($connection);

        $factory = $this->createStub(EavSetupFactory::class);
        $factory->method('create')->willReturn($eav);

        return new AddBundleLayoutAttribute($setup, $factory);
    }
}
