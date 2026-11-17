<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Product\CategoryResolver;

/**
 * The accent colour a product page takes from its category, for the page root's `--category-accent`.
 *
 * The category is the one the eyebrow names (`nebula_nft/catalog/eyebrow_category_depth`), whatever the
 * eyebrow source is. The template sets its `nebula_accent_color` as `--category-accent`; without a value
 * nothing is set, so a skin keeps its own default. Surface and ink are the skin's to derive, for example with
 * `color-mix()`.
 */
class CategoryAccent implements ArgumentInterface
{
    public const ATTRIBUTE = 'nebula_accent_color';

    private const COLOUR = '/^(?:#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|(?:rgb|hsl)a?\(\s*[0-9.%\s,\/-]+\))$/i';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param CategoryResolver $categoryResolver
     * @param CategoryCollectionFactory $categoryCollectionFactory
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly CategoryResolver $categoryResolver,
        private readonly CategoryCollectionFactory $categoryCollectionFactory
    ) {
    }

    /**
     * The category's accent colour.
     *
     * @param Product $product
     * @return string Empty when the category has no valid accent colour.
     */
    public function colour(Product $product): string
    {
        $category = $this->categoryResolver->resolve($product);
        $id = $category ? CategoryResolver::idAtDepth($category, $this->depth()) : null;
        if ($category === null || $id === null) {
            return '';
        }
        $item = $this->categoryCollectionFactory->create()
            ->setStoreId((int) $category->getStoreId())
            ->addIdFilter([(int) $id])
            ->addAttributeToSelect(self::ATTRIBUTE)
            ->getItemById((int) $id);
        return self::sanitise((string) $item?->getData(self::ATTRIBUTE));
    }

    /**
     * Keep a hex, rgb() or hsl() colour; anything else could break out of the style attribute.
     *
     * @param string $value
     * @return string Empty when the value is not such a colour.
     */
    public static function sanitise(string $value): string
    {
        $value = trim($value);

        return preg_match(self::COLOUR, $value) === 1 ? $value : '';
    }

    /**
     * @return int
     */
    private function depth(): int
    {
        return (int) $this->scopeConfig->getValue(ProductHeading::XML_EYEBROW_DEPTH, ScopeInterface::SCOPE_STORE);
    }
}
