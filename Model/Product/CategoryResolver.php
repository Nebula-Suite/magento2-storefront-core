<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Product;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\Registry;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The one category a product page speaks for: the category the visitor came through when the
 * product is in it, otherwise the deepest active category the product is assigned to under this
 * store's root. Shared by the same category strip and the brand spotlight so both name the same one.
 */
class CategoryResolver
{
    /**
     * @param Registry $registry
     * @param StoreManagerInterface $storeManager
     * @param CategoryCollectionFactory $categoryCollectionFactory
     */
    public function __construct(
        private readonly Registry $registry,
        private readonly StoreManagerInterface $storeManager,
        private readonly CategoryCollectionFactory $categoryCollectionFactory
    ) {
    }

    /**
     * Resolve the product's category on the current store.
     *
     * @param Product $product
     * @return Category|null null when the product has no active category on this store
     */
    public function resolve(Product $product): ?Category
    {
        $productCategoryIds = array_map('intval', (array) $product->getCategoryIds());

        $current = $this->registry->registry('current_category');
        if ($current instanceof Category && in_array((int) $current->getId(), $productCategoryIds, true)) {
            return $current;
        }

        $store = $this->storeManager->getStore();
        $rootId = (int) $store->getRootCategoryId();
        /** @var Category $deepest */
        $deepest = $this->categoryCollectionFactory->create()
            ->setStoreId((int) $store->getId())
            ->addIdFilter($productCategoryIds ?: [0])
            ->addAttributeToSelect('name')
            ->addIsActiveFilter()
            ->addPathsFilter(Category::TREE_ROOT_ID . '/' . $rootId . '/')
            ->setOrder('level', 'DESC')
            ->setOrder('entity_id', 'ASC')
            ->setPageSize(1)
            ->getFirstItem();

        return $deepest->getId() ? $deepest : null;
    }

    /**
     * The id of the category at a depth of a category's path, as the product eyebrow counts it.
     *
     * @param Category $category
     * @param int $depth 1 is the top menu category; a depth past the path gives the category itself
     * @return string|null
     */
    public static function idAtDepth(Category $category, int $depth): ?string
    {
        $ids = array_reverse(array_filter(explode(',', (string) $category->getPathInStore())));

        return $ids[min(max(1, $depth), count($ids)) - 1] ?? null;
    }
}
