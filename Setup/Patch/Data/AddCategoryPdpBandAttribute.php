<?php

declare(strict_types=1);

namespace Nebula\NftCore\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Nebula\NftCore\Model\Category\Attribute\Source\PdpBandBlock;
use Nebula\NftCore\Model\Category\PdpBandAttribute;

/**
 * Add the category product page band override, `nebula_pdp_band_block`. Admin shows it in the
 * Content fieldset of `view/adminhtml/ui_component/category_form.xml`. Varchar so an empty value
 * stays empty and inherits.
 */
class AddCategoryPdpBandAttribute implements DataPatchInterface, PatchRevertableInterface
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
        $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup])
            ->addAttribute(Category::ENTITY, PdpBandAttribute::ATTRIBUTE_BLOCK, [
                'type' => 'varchar',
                'input' => 'select',
                'label' => 'Product Page Band Block',
                'source' => PdpBandBlock::class,
                'global' => ScopedAttributeInterface::SCOPE_STORE,
                'group' => 'Content',
                'default' => '',
                'required' => false,
                'user_defined' => false,
                'visible' => true,
                'sort_order' => 62,
            ]);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function revert(): void
    {
        $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup])
            ->removeAttribute(Category::ENTITY, PdpBandAttribute::ATTRIBUTE_BLOCK);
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
}
