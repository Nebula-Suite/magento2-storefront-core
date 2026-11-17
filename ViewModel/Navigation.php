<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Builds the storefront top navigation category tree for the active store.
 *
 * First NFT view model. View models implement ArgumentInterface and are bound
 * to blocks via layout XML <argument xsi:type="object">. They hold no request
 * state and expose typed, render ready data to phtml.
 */
class Navigation implements ArgumentInterface
{
    /** Default levels of nested children to expose below the top level (1 = one dropdown level). */
    private const MENU_DEPTH = 1;

    /** Category attribute holding the optional line beside the megamenu title link. Pro reads it. */
    public const ATTRIBUTE_MENU_TEXT = 'nebula_menu_text';

    /** Category attribute holding the optional short name the top menu shows instead of the category name. Pro reads it. */
    public const ATTRIBUTE_MENU_LABEL = 'nebula_menu_label';

    /** @var array<int, list<array<string, mixed>>> built tree cached per requested depth */
    private array $treeByDepth = [];

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly CollectionFactory $categoryCollectionFactory,
        private readonly CategoryRepositoryInterface $categoryRepository,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Nested menu tree. Each node has the NebulaMenuMapper shape (id, nebulaId, name, type, url, openInNew, cssClass, html,
     * image, layout, badge, headerText, children, hasChildren) plus label. A category has an image URL but no layout or badge;
     * its label is its name and its headerText empty until nft-pro fills them from the category.
     *
     * @param int|null $depth Levels of nested children to expose below the top
     *                        level. Null uses the default (1 = one dropdown
     *                        level). A megamenu uses 2 to reach grandchildren.
     * @return list<array<string, mixed>>
     */
    public function getMenuTree(?int $depth = null): array
    {
        $depth = max(1, $depth ?? self::MENU_DEPTH);
        if (isset($this->treeByDepth[$depth])) {
            return $this->treeByDepth[$depth];
        }

        try {
            $tree = $this->buildTree($depth);
            // A catalog with one top-level category holds its departments one level down.
            if (count($tree) === 1 && $tree[0]['hasChildren']) {
                $tree = $this->buildTree($depth + 1)[0]['children'] ?? [];
            }
            $this->treeByDepth[$depth] = $tree;
        } catch (\Throwable $e) {
            $this->logger->error('NFT navigation tree build failed: ' . $e->getMessage());
            $this->treeByDepth[$depth] = [];
        }

        return $this->treeByDepth[$depth];
    }

    /**
     * Build the nested tree below the store root, `$depth` levels of children below the top level.
     *
     * @param int $depth
     * @return list<array<string, mixed>>
     */
    private function buildTree(int $depth): array
    {
        $store = $this->storeManager->getStore();
        $rootId = (int) $store->getRootCategoryId();
        $root = $this->categoryRepository->get($rootId, (int) $store->getId());
        $rootLevel = (int) $root->getLevel();

        $collection = $this->categoryCollectionFactory->create();
        $collection->setStoreId((int) $store->getId())
            ->addAttributeToSelect(['name', 'url_key', 'url_path', 'image'])
            ->addAttributeToFilter('is_active', 1)
            ->addAttributeToFilter('include_in_menu', 1)
            ->addPathFilter(preg_quote($root->getPath(), '') . '/')
            ->addAttributeToFilter('level', ['lteq' => $rootLevel + $depth + 1])
            ->addUrlRewriteToResult();
        // Order parents before children (for the build), siblings by menu position.
        $collection->getSelect()->order('e.level ASC')->order('e.position ASC');

        $childrenOf = [];
        $byId = [];
        foreach ($collection as $category) {
            $id = (int) $category->getId();
            $name = (string) $category->getName();
            $byId[$id] = [
                'id' => $id,
                'nebulaId' => '',
                'name' => $name,
                'type' => 'category',
                'label' => $name,
                'url' => $category->getUrl(),
                'openInNew' => false,
                'cssClass' => '',
                'html' => '',
                'image' => (string) $category->getImageUrl(),
                'layout' => '',
                'badge' => '',
                'headerText' => '',
            ];
            $childrenOf[(int) $category->getParentId()][] = $id;
        }

        return $this->assemble($rootId, $byId, $childrenOf);
    }

    /**
     * Recursively assemble nodes under a parent id, preserving collection order.
     *
     * @param array<int, array<string, mixed>> $byId
     * @param array<int, int[]> $childrenOf
     * @return list<array<string, mixed>>
     */
    private function assemble(int $parentId, array $byId, array $childrenOf): array
    {
        $nodes = [];
        foreach ($childrenOf[$parentId] ?? [] as $childId) {
            $node = $byId[$childId];
            $node['children'] = $this->assemble($childId, $byId, $childrenOf);
            $node['hasChildren'] = $node['children'] !== [];
            $nodes[] = $node;
        }

        return $nodes;
    }
}
