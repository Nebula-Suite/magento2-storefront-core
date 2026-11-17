<?php

declare(strict_types=1);

namespace Nebula\NftCore\Setup\Patch\Data;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Nebula\NftCore\Model\BundleLayout;
use Nebula\NftCore\Model\Product\Attribute\Source\BundleLayout as Source;

/**
 * Add the per-product bundle layout override, `nebula_bundle_layout`.
 *
 * It goes in the existing Design group rather than a group of its own: a group
 * whose only attribute applies to bundles would show as an empty section on
 * every other product type.
 */
class AddBundleLayoutAttribute implements DataPatchInterface, PatchRevertableInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        $this->eavSetup()->addAttribute(Product::ENTITY, BundleLayout::ATTRIBUTE, [
            'type' => 'varchar',
            'input' => 'select',
            'label' => 'Bundle Page Layout',
            'note' => 'Leave on "Use shop setting" to follow Stores > Configuration > Nebula NFT > Catalog.',
            'source' => Source::class,
            'global' => ScopedAttributeInterface::SCOPE_STORE,
            'apply_to' => 'bundle',
            'group' => 'Design',
            'sort_order' => 90,
            'default' => '',
            'required' => false,
            'user_defined' => false,
            'visible' => true,
            'searchable' => false,
            'filterable' => false,
            'comparable' => false,
            'visible_on_front' => false,
            'used_in_product_listing' => false,
        ]);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function revert(): void
    {
        $this->eavSetup()->removeAttribute(Product::ENTITY, BundleLayout::ATTRIBUTE);
    }

    /**
     * @inheritDoc
     *
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     *
     * @return string[]
     */
    public function getAliases(): array
    {
        return [];
    }

    /**
     * @return \Magento\Eav\Setup\EavSetup
     */
    private function eavSetup(): \Magento\Eav\Setup\EavSetup
    {
        return $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
    }
}
