<?php

declare(strict_types=1);

namespace Nebula\NftCore\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Framework\Setup\Patch\PatchRevertableInterface;
use Nebula\NftCore\ViewModel\CategoryAccent;

/**
 * Add the category accent colour, `nebula_accent_color`: a CSS colour the product page of every product
 * in the category takes as `--category-accent`. Admin shows it beside the product page band block.
 * Varchar so an empty value stays empty.
 */
class AddCategoryAccentColorAttribute implements DataPatchInterface, PatchRevertableInterface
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
            ->addAttribute(Category::ENTITY, CategoryAccent::ATTRIBUTE, [
                'type' => 'varchar',
                'input' => 'text',
                'label' => 'Accent Colour',
                'global' => ScopedAttributeInterface::SCOPE_STORE,
                'group' => 'Content',
                'default' => '',
                'required' => false,
                'user_defined' => false,
                'visible' => true,
                'sort_order' => 63,
            ]);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function revert(): void
    {
        $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup])
            ->removeAttribute(Category::ENTITY, CategoryAccent::ATTRIBUTE);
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
