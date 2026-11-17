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
use Nebula\NftCore\Model\Category\Attribute\Source\GridPromoBlock;
use Nebula\NftCore\Model\Category\GridSlot;

/**
 * Add the category grid promo override, `nebula_grid_promo_block` and `nebula_grid_promo_position`.
 * Admin shows them in the Content fieldset of `view/adminhtml/ui_component/category_form.xml`.
 * Both are varchar so an empty value stays empty and follows the shop setting.
 */
class AddCategoryGridPromoAttributes implements DataPatchInterface, PatchRevertableInterface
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

        $eavSetup->addAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_PROMO_BLOCK, $common + [
            'input' => 'select',
            'label' => 'Grid Promo Block',
            'source' => GridPromoBlock::class,
            'sort_order' => 60,
        ]);
        $eavSetup->addAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_PROMO_POSITION, $common + [
            'input' => 'text',
            'label' => 'Grid Promo After Row',
            'frontend_class' => 'validate-digits',
            'sort_order' => 61,
        ]);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function revert(): void
    {
        $eavSetup = $this->eavSetup();
        $eavSetup->removeAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_PROMO_BLOCK);
        $eavSetup->removeAttribute(Category::ENTITY, GridSlot::ATTRIBUTE_PROMO_POSITION);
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
