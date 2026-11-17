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
use Nebula\NftCore\Model\Category\Attribute\Source\GalleryVariant as Source;
use Nebula\NftCore\Model\GalleryLayout\CategoryLayout;

/**
 * Add the category gallery layout, `nebula_gallery_variant`. Admin shows it through the Design
 * fieldset in `view/adminhtml/ui_component/category_form.xml`, since a category attribute does
 * not appear on the form by itself.
 */
class AddCategoryGalleryVariantAttribute implements DataPatchInterface, PatchRevertableInterface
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
        $this->eavSetup()->addAttribute(Category::ENTITY, CategoryLayout::ATTRIBUTE, [
            'type' => 'varchar',
            'input' => 'select',
            'label' => 'Product Gallery',
            'source' => Source::class,
            'global' => ScopedAttributeInterface::SCOPE_STORE,
            'group' => 'Custom Design',
            'sort_order' => 215,
            'default' => '',
            'required' => false,
            'user_defined' => false,
            'visible' => true,
        ]);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function revert(): void
    {
        $this->eavSetup()->removeAttribute(Category::ENTITY, CategoryLayout::ATTRIBUTE);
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
