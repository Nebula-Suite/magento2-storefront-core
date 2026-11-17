<?php

declare(strict_types=1);

namespace Nebula\NftCore\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Eav\Model\Entity\Attribute\Backend\ArrayBackend;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetup;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Nebula\NftCore\Model\Category\GridSlot;

/**
 * Add the category editorial tile row, `nebula_grid_tile_row`, and turn `nebula_grid_tile_block` into a
 * multiselect that stores a comma separated list. An existing single identifier is already a list of
 * one, so no row of data changes. The old `nebula_grid_tile_position` stays and is read as a fallback.
 */
class AddCategoryGridTileRowAndRotationAttributes implements DataPatchInterface, PatchRevertableInterface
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

        $eavSetup->addAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_TILE_ROW, [
            'type' => 'varchar',
            'global' => ScopedAttributeInterface::SCOPE_STORE,
            'group' => 'Content',
            'default' => '',
            'required' => false,
            'user_defined' => false,
            'visible' => true,
            'input' => 'text',
            'label' => 'Grid Editorial Tile Row',
            'frontend_class' => 'validate-digits',
            'sort_order' => 63,
        ]);
        $eavSetup->updateAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_TILE_BLOCK, [
            'frontend_input' => 'multiselect',
            'backend_model' => ArrayBackend::class,
            'frontend_label' => 'Grid Editorial Tile Blocks',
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
        $eavSetup->removeAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_TILE_ROW);
        $eavSetup->updateAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_TILE_BLOCK, [
            'frontend_input' => 'select',
            'backend_model' => null,
            'frontend_label' => 'Grid Editorial Tile Block',
        ]);
    }

    /**
     * @inheritDoc
     *
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [AddCategoryGridTileAndSubcategoryNavAttributes::class];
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
