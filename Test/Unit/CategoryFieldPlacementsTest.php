<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\NftCore\Plugin\Nebula\CategoryFieldPlacements;
use PHPUnit\Framework\TestCase;

/**
 * Every NFT category content field tells Nebula's form where it lands on the storefront.
 */
class CategoryFieldPlacementsTest extends TestCase
{
    public function testEachContentFieldGetsItsPlacementOnEveryCategoryView(): void
    {
        foreach (['catalog_category_edit', 'catalog_category_edit_refresh', 'catalog_category_edit_unified', 'catalog_category_edit_tabbed_sidebar'] as $id) {
            $fields = $this->resolve('form', $id, [])['overrides']['fields'];

            $this->assertSame(
                ['image', 'description', 'landing_page', 'nebula_grid_promo_block', 'nebula_grid_promo_position', 'nebula_grid_tile_block', 'nebula_grid_tile_row', 'nebula_grid_tile_position', 'nebula_subcategory_nav', 'nebula_bottom_block', 'nebula_pdp_band_block'],
                array_keys($fields),
                $id
            );
            $this->assertSame('grid_tile', $fields['nebula_grid_tile_block']['placement']['slot']);
            $this->assertSame(['kind' => 'band', 'mark' => true], $fields['nebula_grid_tile_block']['placement']['rows'][2]);
        }
    }

    public function testEverySlotAFieldNamesIsInThePageOverview(): void
    {
        $result = $this->resolve('form', 'catalog_category_edit', ['layout' => [['id' => 'tabs', 'type' => 'tabs']]]);

        $overview = $result['layout'][0];
        $this->assertSame('overview', $overview['type']);
        $this->assertSame('tabs', $result['layout'][1]['id']);
        $slots = array_filter(array_column($overview['slots'], 'id'));
        foreach ($result['overrides']['fields'] as $code => $field) {
            $this->assertContains($field['placement']['slot'], $slots, $code);
        }
    }

    public function testTheOverviewIsAddedOnce(): void
    {
        $once = $this->resolve('form', 'catalog_category_edit', ['layout' => []]);
        $twice = $this->resolve('form', 'catalog_category_edit', $once);

        $this->assertCount(1, $twice['layout']);
    }

    public function testTheDefinitionKeepsItsOwnOverridesAndPlacement(): void
    {
        $own = ['rows' => [['kind' => 'band', 'mark' => true]]];
        $fields = $this->resolve('form', 'catalog_category_edit', ['overrides' => ['fields' => [
            'nebula_pdp_band_block' => ['label' => 'Band', 'placement' => $own],
            'nebula_subcategory_nav' => ['label' => 'Nav'],
        ]]])['overrides']['fields'];

        $this->assertSame($own, $fields['nebula_pdp_band_block']['placement']);
        $this->assertSame('Nav', $fields['nebula_subcategory_nav']['label']);
        $this->assertArrayHasKey('placement', $fields['nebula_subcategory_nav']);
    }

    public function testOtherFormsAreLeftAlone(): void
    {
        $this->assertSame([], $this->resolve('form', 'catalog_product_edit', []));
        $this->assertSame([], $this->resolve('grid', 'catalog_category_edit', []));
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    private function resolve(string $type, string $id, array $definition): array
    {
        return (new CategoryFieldPlacements())->afterResolve(
            $this->createStub(DefinitionResolverInterface::class),
            $definition,
            $type,
            $id
        );
    }
}
