<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;

/**
 * The child categories a category page shows as image cards above the product grid.
 *
 * The shop setting (Nebula NFT > Catalog > Subcategory Nav) is off by default. A category overrides it
 * with `nebula_subcategory_nav` (SHOW, HIDE, or empty to follow the shop). Only active children that
 * are in the menu are listed, in menu order; a child without an image still gets a card.
 */
class SubcategoryNav implements ArgumentInterface
{
    public const XML_ENABLED = 'nebula_nft/catalog/subcategory_nav';
    public const ATTRIBUTE = 'nebula_subcategory_nav';

    public const SHOW = '1';
    public const HIDE = '0';

    /** Card image box, 4:5 like the product cards. */
    private const IMAGE_SIZES = [[240, 300], [480, 600]];

    /** @var list<array{id: int, name: string, url: string, src: string, srcset: string}>|null */
    private ?array $items = null;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Resolver $layerResolver,
        private readonly CollectionFactory $categoryCollectionFactory,
        private readonly CategoryBanner $banner,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * The cards for the current category, empty when the nav is off or there are no children.
     *
     * @return list<array{id: int, name: string, url: string, src: string, srcset: string}>
     */
    public function items(): array
    {
        return $this->items ??= $this->load();
    }

    /**
     * @return list<array{id: int, name: string, url: string, src: string, srcset: string}>
     */
    private function load(): array
    {
        $category = $this->layerResolver->get()->getCurrentCategory();
        $enabled = self::enabled(
            (string) $category->getData(self::ATTRIBUTE),
            $this->scopeConfig->isSetFlag(self::XML_ENABLED, ScopeInterface::SCOPE_STORE)
        );
        if (!$enabled || !$category->getId()) {
            return [];
        }

        try {
            $collection = $this->categoryCollectionFactory->create();
            $collection->setStoreId((int) $category->getStoreId())
                ->addAttributeToSelect(['name', 'image', 'url_key', 'url_path'])
                ->addAttributeToFilter('is_active', 1)
                ->addAttributeToFilter('include_in_menu', 1)
                ->addUrlRewriteToResult()
                ->addFieldToFilter('parent_id', (int) $category->getId())
                ->setOrder('position', 'ASC');

            $items = [];
            /** @var Category $child */
            foreach ($collection as $child) {
                $items[] = [
                    'id' => (int) $child->getId(),
                    'name' => (string) $child->getName(),
                    'url' => (string) $child->getUrl(),
                ] + $this->image($child);
            }

            return $items;
        } catch (\Throwable $e) {
            $this->logger->error('NFT subcategory nav failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Cache tags of the listed children, so changing one purges the parent page from full page cache.
     *
     * @return list<string>
     */
    public function identities(): array
    {
        return array_map(static fn (array $item): string => Category::CACHE_TAG . '_' . $item['id'], $this->items());
    }

    /**
     * Combine the category override with the shop setting.
     *
     * @param string $categoryValue SHOW, HIDE, or '' to follow the shop
     * @param bool $shopEnabled shop setting switch
     * @return bool
     */
    public static function enabled(string $categoryValue, bool $shopEnabled): bool
    {
        return match (trim($categoryValue)) {
            self::SHOW => true,
            self::HIDE => false,
            default => $shopEnabled,
        };
    }

    /**
     * @param Category $child
     * @return array{src: string, srcset: string} both '' when the child has no image
     */
    private function image(Category $child): array
    {
        $url = $this->banner->imageUrl($child);
        if ($url === '') {
            return ['src' => '', 'srcset' => ''];
        }

        $entries = [];
        foreach (self::IMAGE_SIZES as [$width, $height]) {
            $entries[] = $this->banner->optimise($url, $width, $height) . ' ' . $width . 'w';
        }
        [$width, $height] = self::IMAGE_SIZES[0];

        return ['src' => $this->banner->optimise($url, $width, $height), 'srcset' => implode(', ', $entries)];
    }
}
