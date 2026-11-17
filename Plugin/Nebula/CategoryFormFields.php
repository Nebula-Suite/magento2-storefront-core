<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Nebula;

use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Edition\ProTier;
use Nebula\NftCore\Model\Category\GridSlot;
use Nebula\NftCore\Model\GalleryLayout\CategoryLayout;
use Nebula\NftCore\ViewModel\CategoryBottom;
use Nebula\NftCore\ViewModel\CategoryAccent;
use Nebula\NftCore\Model\Category\PdpBandAttribute;
use Nebula\NftCore\ViewModel\SubcategoryNav;

/**
 * Puts NFT's category attributes on Nebula's category form, in one Promotions tab after the Content
 * tab: the Category hero slot for Pro's launcher, the product grid promo and tile fields, the product
 * page band and gallery, and the subcategory nav. Each slot that has a storefront spot carries a
 * schematic of it. Fields Magento ships stay where they are. Another module adds its own fields to a
 * section through `sectionFields` (section id => field codes); nft-pro adds the menu label and text.
 *
 * Nebula's admin renders the category form from a JSON definition, not from `category_form.xml`, so
 * the UI component file never applies there. A field a view already lists is left where it is.
 * Without Nebula's admin installed nothing resolves and this never runs.
 *
 * Without Pro, the Pro attributes stay on the form so Free merchants see what Pro adds, but disabled.
 */
class CategoryFormFields
{
    private const FORM_IDS = [
        'catalog_category_edit',
        'catalog_category_edit_refresh',
        'catalog_category_edit_unified',
        'catalog_category_edit_tabbed_sidebar',
    ];

    /** The Promotions tab follows the tab holding this field, or leads the tabs when none does. */
    private const TAB_AFTER = 'landing_page';

    private const TAB_ID = 'nebula_promotions_tab';

    private const PRO_NOTE = 'Available with Nebula NFT Pro.';

    private const PROMOTIONS_FIELDS = [
        GridSlot::ATTRIBUTE_PROMO_BLOCK,
        GridSlot::ATTRIBUTE_PROMO_POSITION,
        GridSlot::ATTRIBUTE_TILE_BLOCK,
        GridSlot::ATTRIBUTE_TILE_ROW,
        GridSlot::ATTRIBUTE_TILE_POSITION,
        CategoryBottom::ATTRIBUTE_BLOCK,
        PdpBandAttribute::ATTRIBUTE_BLOCK,
        CategoryAccent::ATTRIBUTE,
        CategoryLayout::ATTRIBUTE,
        SubcategoryNav::ATTRIBUTE,
    ];

    /**
     * @param Edition $edition
     * @param array<string, array<string, string>> $sectionFields section id => field codes added after its own
     */
    public function __construct(
        private readonly Edition $edition,
        private readonly array $sectionFields = []
    ) {
    }

    /**
     * @param DefinitionResolverInterface $subject
     * @param array<string, mixed> $result
     * @param string $type
     * @param string $id
     * @return array<string, mixed>
     */
    public function afterResolve(DefinitionResolverInterface $subject, array $result, string $type, string $id): array
    {
        if ($type !== 'form' || !in_array($id, self::FORM_IDS, true) || !isset($result['layout'])) {
            return $result;
        }

        $fields = [...self::PROMOTIONS_FIELDS, ...array_merge([], ...array_map('array_values', array_values($this->sectionFields)))];
        if (array_intersect($fields, $this->listedFields($result['layout'])) === []) {
            $result['layout'] = $this->addTab($result['layout']);
        }

        $result['overrides']['fields'][GridSlot::ATTRIBUTE_TILE_POSITION]['readonly'] = true;
        $result['overrides']['fields'][GridSlot::ATTRIBUTE_TILE_POSITION]['note']
            ??= 'Replaced by Grid Editorial Tile Row. Kept only so existing values stay visible.';

        if (!$this->edition->isPro()) {
            foreach (ProTier::CATEGORY_ATTRIBUTES as $code) {
                $result['overrides']['fields'][$code]['disabled'] = true;
                $result['overrides']['fields'][$code]['note'] = self::PRO_NOTE;
            }
        }

        return $result;
    }

    /**
     * Collects every field code the layout lists, at any depth.
     *
     * @param array<int, mixed> $nodes
     * @return string[]
     */
    private function listedFields(array $nodes): array
    {
        $listed = [];
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }
            $listed[] = $node['fields'] ?? [];
            $listed[] = $this->listedFields($node['children'] ?? []);
        }

        return array_merge([], ...$listed);
    }

    /**
     * Adds the Promotions tab to the tabs node, after the tab holding the landing page or first when
     * none does. A layout without a tabs node gets the tab at its root.
     *
     * @param array<int, mixed> $nodes
     * @return array<int, mixed>
     */
    private function addTab(array $nodes): array
    {
        $found = false;
        $nodes = $this->insertTab($nodes, $found);

        return $found ? $nodes : [...$nodes, $this->tab()];
    }

    /**
     * @param array<int, mixed> $nodes
     * @param bool $found
     * @return array<int, mixed>
     */
    private function insertTab(array $nodes, bool &$found): array
    {
        foreach ($nodes as &$node) {
            if (!is_array($node) || $found) {
                continue;
            }
            if (($node['type'] ?? '') === 'tabs') {
                $at = 0;
                foreach ($node['children'] ?? [] as $i => $tab) {
                    if (in_array(self::TAB_AFTER, $this->listedFields([$tab]), true)) {
                        $at = $i + 1;
                    }
                }
                array_splice($node['children'], $at, 0, [$this->tab()]);
                $found = true;
            } elseif (!empty($node['children'])) {
                $node['children'] = $this->insertTab($node['children'], $found);
            }
        }

        return $nodes;
    }

    /**
     * @return array<string, mixed>
     */
    private function tab(): array
    {
        $tab = [
            'id' => self::TAB_ID,
            'label' => 'Promotions',
            'children' => [
                ['id' => 'nebula_promotions_category_hero', 'type' => 'section', 'label' => 'Category hero', 'children' => []],
                [
                    'id' => 'nebula_promotions_product_grid',
                    'type' => 'section',
                    'label' => 'Product grid',
                    'fields' => [
                        GridSlot::ATTRIBUTE_PROMO_BLOCK,
                        GridSlot::ATTRIBUTE_PROMO_POSITION,
                        GridSlot::ATTRIBUTE_TILE_BLOCK,
                        GridSlot::ATTRIBUTE_TILE_ROW,
                        GridSlot::ATTRIBUTE_TILE_POSITION,
                    ],
                    'placements' => [
                        ['title' => 'Grid band'] + CategoryFieldPlacements::GRID_BAND,
                        ['title' => 'Grid tile'] + CategoryFieldPlacements::GRID_TILE,
                    ],
                ],
                [
                    'id' => 'nebula_promotions_after_grid',
                    'type' => 'section',
                    'label' => 'After the product grid',
                    'fields' => [CategoryBottom::ATTRIBUTE_BLOCK],
                    'placements' => [['title' => 'Bottom block'] + CategoryFieldPlacements::BOTTOM_BLOCK],
                ],
                [
                    'id' => 'nebula_promotions_product_page',
                    'type' => 'section',
                    'label' => 'Product page',
                    'fields' => [PdpBandAttribute::ATTRIBUTE_BLOCK, CategoryAccent::ATTRIBUTE, CategoryLayout::ATTRIBUTE],
                    'placements' => [['title' => 'Product page band'] + CategoryFieldPlacements::PDP_BAND],
                ],
                [
                    'id' => 'nebula_promotions_menu_navigation',
                    'type' => 'section',
                    'label' => 'Menu and navigation',
                    'fields' => [SubcategoryNav::ATTRIBUTE],
                ],
            ],
        ];
        foreach ($tab['children'] as &$section) {
            $added = array_values($this->sectionFields[$section['id']] ?? []);
            if ($added !== []) {
                $section['fields'] = [...$section['fields'] ?? [], ...$added];
            }
        }

        return $tab;
    }
}
