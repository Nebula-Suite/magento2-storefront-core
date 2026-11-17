<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Catalog;

use Magento\Catalog\Helper\Data;
use Magento\Catalog\Model\Category;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Product\CategoryResolver;

/**
 * Give a product page reached without a category in its URL the category path of the category
 * `CategoryResolver` picks, so the breadcrumb, the strip and the brand spotlight name the same one.
 */
class BreadcrumbCategoryPath
{
    public const XML_ENABLED = 'nebula_nft/catalog/breadcrumb_category_path';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param CategoryResolver $categoryResolver
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CategoryResolver $categoryResolver
    ) {
    }

    /**
     * Prepend the resolved category's path when Magento built a product-only path.
     *
     * @param Data $subject
     * @param array<string, array<string, mixed>> $result
     * @return array<string, array<string, mixed>>
     */
    public function afterGetBreadcrumbPath(Data $subject, array $result): array
    {
        $product = $subject->getProduct();
        if (
            !$product
            || $subject->getCategory()
            || !$this->scopeConfig->isSetFlag(self::XML_ENABLED, ScopeInterface::SCOPE_STORE)
        ) {
            return $result;
        }

        $category = $this->categoryResolver->resolve($product);
        if (!$category) {
            return $result;
        }

        return self::categoryCrumbs($category) + $result;
    }

    /**
     * Build the crumbs from the store's top category down to the given one, as Magento does.
     *
     * @param Category $category
     * @return array<string, array<string, mixed>>
     */
    public static function categoryCrumbs(Category $category): array
    {
        $parents = $category->getParentCategories();
        $crumbs = [];
        foreach (array_reverse(explode(',', (string) $category->getPathInStore())) as $id) {
            if (isset($parents[$id]) && $parents[$id]->getName()) {
                $crumbs['category' . $id] = [
                    'label' => $parents[$id]->getName(),
                    'link' => $parents[$id]->getUrl(),
                ];
            }
        }

        return $crumbs;
    }
}
