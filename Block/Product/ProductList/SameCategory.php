<?php

declare(strict_types=1);

namespace Nebula\NftCore\Block\Product\ProductList;

use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Block\Product\Context;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogInventory\Helper\Stock;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Product\CategoryResolver;

/**
 * Products from the current product's category, for the product page strip next to related and
 * up-sell. Answers getItems() like Magento's Related block, so linked.phtml renders it unchanged.
 *
 * The category comes from CategoryResolver. Out of stock products follow Display Out of Stock
 * Products, like a category page. In fallback mode the strip stands in for related products and
 * stays empty when the related block has items.
 *
 * Store config adds an optional eyebrow above the heading and a link to the category beside it.
 *
 * Data: heading (string) a phrase whose %1 is the category name, see getHeadingArguments(); limit (int) how many
 * products, overridden by the store config; related_block (string) the layout name of the related block.
 */
class SameCategory extends AbstractProduct implements IdentityInterface
{
    public const MODE_OFF = '0';
    public const MODE_ALWAYS = '1';
    public const MODE_FALLBACK = '2';

    private const XML_MODE = 'nebula_nft/catalog/same_category_strip';
    private const XML_LIMIT = 'nebula_nft/catalog/same_category_limit';
    private const XML_EYEBROW = 'nebula_nft/catalog/same_category_eyebrow';
    private const XML_LINK = 'nebula_nft/catalog/same_category_link';
    private const DEFAULT_HEADING = 'More from %1';
    private const DEFAULT_LIMIT = 8;
    private const DEFAULT_RELATED_BLOCK = 'catalog.product.related';

    /** @var Collection|null */
    private ?Collection $items = null;

    /** @var Category|null|false false until resolved, null when the product has no usable category */
    private Category|null|false $category = false;

    /**
     * @param Context $context
     * @param CollectionFactory $collectionFactory
     * @param CategoryResolver $categoryResolver
     * @param Visibility $visibility
     * @param Stock $stock
     * @param array<string, mixed> $data
     */
    public function __construct(
        Context $context,
        private readonly CollectionFactory $collectionFactory,
        private readonly CategoryResolver $categoryResolver,
        private readonly Visibility $visibility,
        private readonly Stock $stock,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * The other products in the category, in the category's own order.
     *
     * @return Collection|array{}
     */
    public function getItems(): Collection|array
    {
        if ($this->items !== null) {
            return $this->items;
        }
        $product = $this->getProduct();
        $category = $this->getCategory();
        if (!$category || ($this->isFallback() && $this->hasRelatedItems())) {
            return [];
        }

        $collection = $this->collectionFactory->create();
        $collection->addCategoryFilter($category)
            ->addStoreFilter()
            ->setVisibility($this->visibility->getVisibleInCatalogIds())
            ->addIdFilter([(int) $product->getId()], true)
            ->addAttributeToSelect('required_options')
            ->addAttributeToSort('position')
            ->setPageSize($this->getLimit())
            ->setCurPage(1);
        $this->_addProductAttributesAndPrices($collection);
        $this->stock->addIsInStockFilterToCollection($collection);
        $collection->load();

        foreach ($collection as $item) {
            $item->setDoNotUseCategoryId(true);
        }

        return $this->items = $collection;
    }

    /**
     * How many products the strip shows: the store config, else the layout's limit, else 8.
     *
     * @return int
     */
    public function getLimit(): int
    {
        $configured = (int) $this->_scopeConfig->getValue(self::XML_LIMIT, ScopeInterface::SCOPE_STORE);

        return $configured > 0 ? $configured : ((int) $this->getData('limit') ?: self::DEFAULT_LIMIT);
    }

    /**
     * Whether the strip only shows for products without related products.
     *
     * @return bool
     */
    private function isFallback(): bool
    {
        return (string) $this->_scopeConfig->getValue(self::XML_MODE, ScopeInterface::SCOPE_STORE)
            === self::MODE_FALLBACK;
    }

    /**
     * Whether the related block on this page lists any product.
     *
     * @return bool
     */
    private function hasRelatedItems(): bool
    {
        $name = (string) ($this->getData('related_block') ?: self::DEFAULT_RELATED_BLOCK);
        $related = $this->getLayout()->getBlock($name);
        if (!$related || !method_exists($related, 'getItems')) {
            return false;
        }
        $items = $related->getItems();

        return is_countable($items) && count($items) > 0;
    }

    /**
     * The strip's title phrase, for the template to translate with getHeadingArguments().
     *
     * @return string
     */
    public function getHeading(): string
    {
        return (string) ($this->getData('heading') ?: self::DEFAULT_HEADING);
    }

    /**
     * The values for the heading phrase's placeholders: the category name.
     *
     * @return string[]
     */
    public function getHeadingArguments(): array
    {
        $category = $this->getCategory();

        return [$category ? (string) $category->getName() : ''];
    }

    /**
     * The small label above the heading, translated; empty for none.
     *
     * @return string
     */
    public function getEyebrow(): string
    {
        $eyebrow = (string) $this->_scopeConfig->getValue(self::XML_EYEBROW, ScopeInterface::SCOPE_STORE);

        return $eyebrow === '' ? '' : (string) __($eyebrow);
    }

    /**
     * The link to the strip's category beside the heading, when configured and the product has a category.
     *
     * @return array{url: string, label: string}|null
     */
    public function getCategoryLink(): ?array
    {
        if (!$this->_scopeConfig->isSetFlag(self::XML_LINK, ScopeInterface::SCOPE_STORE)) {
            return null;
        }
        $category = $this->getCategory();

        return $category ? ['url' => (string) $category->getUrl(), 'label' => (string) __('Explore the collection')] : null;
    }

    /**
     * The category the strip draws from, or null when the product has none on this store.
     *
     * @return Category|null
     */
    public function getCategory(): ?Category
    {
        if ($this->category !== false) {
            return $this->category;
        }

        return $this->category = $this->categoryResolver->resolve($this->getProduct());
    }

    /**
     * @return string[]
     */
    public function getIdentities(): array
    {
        $identities = [];
        $category = $this->getCategory();
        if ($category) {
            $identities[] = $category->getIdentities();
        }
        foreach ($this->getItems() as $item) {
            $identities[] = $item->getIdentities();
        }

        return array_merge([], ...$identities);
    }
}
