<?php

declare(strict_types=1);

namespace Nebula\NftCore\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Nebula\NftCore\Model\Category\Attribute\Source\BottomBlock;
use Nebula\NftCore\ViewModel\CategoryBottom;

/**
 * Add the category bottom block override, `nebula_bottom_block`. Admin shows it in the
 * Content fieldset of `view/adminhtml/ui_component/category_form.xml`. Varchar so an empty value
 * stays empty and inherits.
 */
class AddCategoryBottomBlockAttribute implements DataPatchInterface, PatchRevertableInterface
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
            ->addAttribute(Category::ENTITY, CategoryBottom::ATTRIBUTE_BLOCK, [
                'type' => 'varchar',
                'input' => 'select',
                'label' => 'Category Bottom Block',
                'source' => BottomBlock::class,
                'global' => ScopedAttributeInterface::SCOPE_STORE,
                'group' => 'Content',
                'default' => '',
                'required' => false,
                'user_defined' => false,
                'visible' => true,
                'sort_order' => 64,
            ]);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function revert(): void
    {
        $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup])
            ->removeAttribute(Category::ENTITY, CategoryBottom::ATTRIBUTE_BLOCK);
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
