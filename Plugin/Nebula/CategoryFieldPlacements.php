<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Nebula;

use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\NftCore\Model\Category\GridSlot;
use Nebula\NftCore\ViewModel\CategoryBottom;
use Nebula\NftCore\Model\Category\PdpBandAttribute;
use Nebula\NftCore\ViewModel\SubcategoryNav;

/**
 * Tells Nebula's category form where on the storefront each content field lands: a page overview at
 * the top of the form lists the category page's slots, and each field's "Where this appears" marks
 * its slot there. The rows are kept for an admin without the overview, which draws them per field.
 *
 * Nebula's form engine draws the schematic from generic rows (`heading`, `tiles`, `cards`, `band`,
 * `media`) and knows nothing about these fields; the placement is NFT's to describe. Without
 * Nebula's admin installed nothing resolves and this never runs.
 */
class CategoryFieldPlacements
{
    private const FORM_IDS = [
        'catalog_category_edit',
        'catalog_category_edit_refresh',
        'catalog_category_edit_unified',
        'catalog_category_edit_tabbed_sidebar',
    ];

    /**
     * The category page from top to bottom, then the product page band the category sets. Each id
     * is what a field's placement `slot` names; a slot without one is page context.
     */
    public const SLOTS = [
        ['id' => 'banner', 'label' => 'Banner or hero', 'kind' => 'band'],
        ['id' => 'title', 'label' => 'Title and description', 'kind' => 'heading'],
        ['id' => 'subcategory_nav', 'label' => 'Subcategory cards', 'kind' => 'tiles'],
        ['id' => 'static_block', 'label' => 'Static block', 'kind' => 'band'],
        ['label' => 'Products', 'kind' => 'cards'],
        ['id' => 'grid_band', 'label' => 'Grid band', 'kind' => 'band'],
        ['label' => 'Products', 'kind' => 'cards'],
        ['id' => 'grid_tile', 'label' => 'Grid tile', 'kind' => 'band'],
        ['label' => 'Products', 'kind' => 'cards'],
        ['id' => 'bottom_block', 'label' => 'Bottom block', 'kind' => 'band'],
        ['label' => 'Product details', 'kind' => 'media', 'page' => 'Product pages in this category'],
        ['id' => 'pdp_band', 'label' => 'Product page band', 'kind' => 'band'],
        ['label' => 'Related products', 'kind' => 'cards'],
    ];

    private const OVERVIEW_ID = 'nebula_page_overview';

    public const GRID_BAND = [
        'caption' => 'A band between rows of the product grid, on the first page.',
        'rows' => [['kind' => 'heading'], ['kind' => 'cards'], ['kind' => 'band', 'mark' => true], ['kind' => 'cards']],
    ];

    public const GRID_TILE = [
        'caption' => 'A full width tile on its own row of the product grid, on the first page.',
        'rows' => [['kind' => 'heading'], ['kind' => 'cards'], ['kind' => 'band', 'mark' => true], ['kind' => 'cards']],
    ];

    public const SUBCATEGORY_NAV = [
        'caption' => 'Child category cards above the product grid.',
        'rows' => [['kind' => 'heading'], ['kind' => 'tiles', 'mark' => true], ['kind' => 'cards'], ['kind' => 'cards']],
    ];

    public const BOTTOM_BLOCK = [
        'caption' => 'A section after the product grid and pagination, on every page.',
        'rows' => [['kind' => 'heading'], ['kind' => 'cards'], ['kind' => 'cards'], ['kind' => 'band', 'mark' => true]],
    ];

    public const PDP_BAND = [
        'caption' => 'A band below the details on the page of every product in this category.',
        'rows' => [['kind' => 'media'], ['kind' => 'band', 'mark' => true], ['kind' => 'cards']],
    ];

    /**
     * @param DefinitionResolverInterface $subject
     * @param array<string, mixed> $result
     * @param string $type
     * @param string $id
     * @return array<string, mixed>
     */
    public function afterResolve(DefinitionResolverInterface $subject, array $result, string $type, string $id): array
    {
        if ($type !== 'form' || !in_array($id, self::FORM_IDS, true)) {
            return $result;
        }

        $placements = [
            'image' => ['slot' => 'banner'],
            'description' => ['slot' => 'title'],
            'landing_page' => ['slot' => 'static_block'],
            GridSlot::ATTRIBUTE_PROMO_BLOCK => ['slot' => 'grid_band'] + self::GRID_BAND,
            GridSlot::ATTRIBUTE_PROMO_POSITION => ['slot' => 'grid_band'] + self::GRID_BAND,
            GridSlot::ATTRIBUTE_TILE_BLOCK => ['slot' => 'grid_tile'] + self::GRID_TILE,
            GridSlot::ATTRIBUTE_TILE_ROW => ['slot' => 'grid_tile'] + self::GRID_TILE,
            GridSlot::ATTRIBUTE_TILE_POSITION => ['slot' => 'grid_tile'] + self::GRID_TILE,
            SubcategoryNav::ATTRIBUTE => ['slot' => 'subcategory_nav'] + self::SUBCATEGORY_NAV,
            CategoryBottom::ATTRIBUTE_BLOCK => ['slot' => 'bottom_block'] + self::BOTTOM_BLOCK,
            PdpBandAttribute::ATTRIBUTE_BLOCK => ['slot' => 'pdp_band'] + self::PDP_BAND,
        ];
        foreach ($placements as $code => $placement) {
            $result['overrides']['fields'][$code]['placement'] ??= $placement;
        }

        if (isset($result['layout']) && !$this->hasNode($result['layout'], self::OVERVIEW_ID)) {
            array_unshift($result['layout'], [
                'id' => self::OVERVIEW_ID,
                'type' => 'overview',
                'label' => 'Category page overview',
                'slots' => self::SLOTS,
            ]);
        }

        return $result;
    }

    /**
     * Whether a node with this id sits anywhere in the layout.
     *
     * @param array<int, mixed> $nodes
     * @param string $id
     * @return bool
     */
    private function hasNode(array $nodes, string $id): bool
    {
        foreach ($nodes as $node) {
            if (is_array($node) && (($node['id'] ?? null) === $id || $this->hasNode($node['children'] ?? [], $id))) {
                return true;
            }
        }

        return false;
    }
}
