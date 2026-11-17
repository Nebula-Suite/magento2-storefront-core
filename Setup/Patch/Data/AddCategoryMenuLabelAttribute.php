<?php

declare(strict_types=1);

namespace Nebula\NftCore\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Nebula\NftCore\ViewModel\Navigation;

/**
 * Add the category menu label, `nebula_menu_label`: an optional short name the top menu shows
 * instead of the category name. Admin shows it in the Content fieldset of
 * `view/adminhtml/ui_component/category_form.xml`. Empty by default, and empty keeps the name.
 */
class AddCategoryMenuLabelAttribute implements DataPatchInterface, PatchRevertableInterface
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
            ->addAttribute(Category::ENTITY, Navigation::ATTRIBUTE_MENU_LABEL, [
                'type' => 'varchar',
                'input' => 'text',
                'label' => 'Menu Label',
                'global' => ScopedAttributeInterface::SCOPE_STORE,
                'group' => 'Content',
                'default' => '',
                'required' => false,
                'user_defined' => false,
                'visible' => true,
                'sort_order' => 67,
            ]);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function revert(): void
    {
        $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup])
            ->removeAttribute(Category::ENTITY, Navigation::ATTRIBUTE_MENU_LABEL);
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
