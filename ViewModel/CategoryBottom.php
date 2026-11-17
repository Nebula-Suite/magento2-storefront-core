<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Category\GridSlot;

/**
 * The CMS block a category page shows after the product grid and pagination, on every page.
 *
 * The shop setting (Nebula NFT > Catalog > Category Bottom Block) is empty, so off, by default.
 * A category overrides it with `nebula_bottom_block` (a block identifier, or NONE to hide it); an
 * empty value inherits from the parent category, then the shop setting, so subcategories show
 * their department's block.
 */
class CategoryBottom implements ArgumentInterface
{
    public const XML_BLOCK = 'nebula_nft/catalog/bottom_block';

    public const ATTRIBUTE_BLOCK = 'nebula_bottom_block';

    /** Category value that hides the block whatever the shop setting says. */
    public const NONE = GridSlot::NONE;

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param Resolver $layerResolver
     * @param CategoryCollectionFactory $categoryCollectionFactory
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Resolver $layerResolver,
        private readonly CategoryCollectionFactory $categoryCollectionFactory
    ) {
    }

    /**
     * The CMS block identifier for the current category page.
     *
     * @return string|null null when no block shows
     */
    public function identifier(): ?string
    {
        $category = $this->category();

        return self::resolve(
            $category ? $this->categoryValues($category) : [],
            (string) $this->scopeConfig->getValue(self::XML_BLOCK, ScopeInterface::SCOPE_STORE)
        );
    }

    /**
     * Cache tags of the category and its parents, whose override can pick the block. Returned even when
     * no block shows, so adding or removing a parent override purges the category page.
     *
     * @return string[]
     */
    public function categoryIdentities(): array
    {
        $category = $this->category();

        return array_map(
            static fn (int $id): string => Category::CACHE_TAG . '_' . $id,
            $category ? array_map('intval', $category->getPathIds()) : []
        );
    }

    /**
     * Combine the category overrides with the shop setting.
     *
     * @param string[] $categoryValues the category's value first, then each parent's up to the root
     * @param string $shopBlock shop setting block identifier, empty for none
     * @return string|null
     */
    public static function resolve(array $categoryValues, string $shopBlock): ?string
    {
        foreach ($categoryValues as $value) {
            $value = trim($value);
            if ($value === self::NONE) {
                return null;
            }
            if ($value !== '') {
                return $value;
            }
        }

        $shopBlock = trim($shopBlock);

        return $shopBlock !== '' && $shopBlock !== self::NONE ? $shopBlock : null;
    }

    /**
     * @return Category|null
     */
    private function category(): ?Category
    {
        $category = $this->layerResolver->get()->getCurrentCategory();

        return $category instanceof Category && $category->getId() ? $category : null;
    }

    /**
     * The override value of the category and of each of its parents, nearest first.
     *
     * @param Category $category
     * @return string[]
     */
    private function categoryValues(Category $category): array
    {
        $pathIds = array_reverse(array_map('intval', $category->getPathIds()));
        $collection = $this->categoryCollectionFactory->create()
            ->setStoreId((int) $category->getStoreId())
            ->addIdFilter($pathIds ?: [0])
            ->addAttributeToSelect(self::ATTRIBUTE_BLOCK);

        $values = [];
        foreach ($pathIds as $id) {
            $values[] = (string) $collection->getItemById($id)?->getData(self::ATTRIBUTE_BLOCK);
        }

        return $values;
    }
}
