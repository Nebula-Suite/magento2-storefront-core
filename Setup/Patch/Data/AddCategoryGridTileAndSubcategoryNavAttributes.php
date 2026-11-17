<?php

declare(strict_types=1);

namespace Nebula\NftCore\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Nebula\NftCore\Model\Category\Attribute\Source\GridTileBlock;
use Nebula\NftCore\Model\Category\Attribute\Source\SubcategoryNav as SubcategoryNavSource;
use Nebula\NftCore\Model\Category\GridSlot;
use Nebula\NftCore\ViewModel\SubcategoryNav;

/**
 * Add the category editorial tile override, `nebula_grid_tile_block` and `nebula_grid_tile_position`,
 * and the subcategory nav switch, `nebula_subcategory_nav`. Admin shows them in the Content fieldset
 * of `view/adminhtml/ui_component/category_form.xml`. All are varchar so an empty value stays empty
 * and follows the shop setting.
 */
class AddCategoryGridTileAndSubcategoryNavAttributes implements DataPatchInterface, PatchRevertableInterface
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
        $this->moduleDataSetup->getConnection()->startSetup();
        $eavSetup = $this->eavSetup();
        $common = [
            'type' => 'varchar',
            'global' => ScopedAttributeInterface::SCOPE_STORE,
            'group' => 'Content',
            'default' => '',
            'required' => false,
            'user_defined' => false,
            'visible' => true,
        ];

        $eavSetup->addAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_TILE_BLOCK, $common + [
            'input' => 'select',
            'label' => 'Grid Editorial Tile Block',
            'source' => GridTileBlock::class,
            'sort_order' => 62,
        ]);
        $eavSetup->addAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_TILE_POSITION, $common + [
            'input' => 'text',
            'label' => 'Grid Editorial Tile After Card',
            'frontend_class' => 'validate-digits',
            'sort_order' => 63,
        ]);
        $eavSetup->addAttribute(Category::ENTITY, SubcategoryNav::ATTRIBUTE, $common + [
            'input' => 'select',
            'label' => 'Subcategory Nav',
            'source' => SubcategoryNavSource::class,
            'sort_order' => 64,
        ]);
        $this->moduleDataSetup->getConnection()->endSetup();

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function revert(): void
    {
        $eavSetup = $this->eavSetup();
        $eavSetup->removeAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_TILE_BLOCK);
        $eavSetup->removeAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_TILE_POSITION);
        $eavSetup->removeAttribute(Category::ENTITY, SubcategoryNav::ATTRIBUTE);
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
     * @return EavSetup
     */
    private function eavSetup(): EavSetup
    {
        return $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
    }
}
