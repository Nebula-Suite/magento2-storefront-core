<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\Component\Api\V1\DefinitionResolverInterface;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Edition\ProTier;
use Nebula\NftCore\Plugin\Nebula\CategoryFieldPlacements;
use Nebula\NftCore\Plugin\Nebula\CategoryFormFields;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * NFT's category fields on every view of Nebula's category form.
 */
class CategoryFormFieldsTest extends TestCase
{
    private const GRID_FIELDS = [
        'nebula_grid_promo_block',
        'nebula_grid_promo_position',
        'nebula_grid_tile_block',
        'nebula_grid_tile_row',
        'nebula_grid_tile_position',
    ];

    private const PRO_FIELDS = [
        'nebula_promotions_menu_navigation' => ['menu_text' => 'nebula_menu_text', 'menu_label' => 'nebula_menu_label'],
    ];

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>, 2: string[]}>
     */
    public static function views(): array
    {
        return [
            'refreshed' => ['catalog_category_edit_refresh', self::tabbed(), ['general_tab', 'content_tab', 'nebula_promotions_tab', 'seo_tab']],
            'tabbed sidebar' => ['catalog_category_edit_tabbed_sidebar', self::tabbed(), ['general_tab', 'content_tab', 'nebula_promotions_tab', 'seo_tab']],
            'unified' => ['catalog_category_edit_unified', self::unified(), ['nebula_promotions_tab', 'products_tab', 'design_tab']],
            'standard' => ['catalog_category_edit', self::standard(), ['nebula_promotions_tab', 'products_tab', 'design_tab']],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function forms(): array
    {
        return array_map(static fn (array $view): array => [$view[0], $view[1]], self::views());
    }

    /**
     * @param string $form
     * @param array<string, mixed> $definition
     * @param string[] $tabIds
     */
    #[DataProvider('views')]
    public function testPromotionsIsATopLevelTabInTheRightPlace(string $form, array $definition, array $tabIds): void
    {
        $tabs = $this->tabs($this->resolve('form', $form, $definition)['layout']);

        $this->assertSame($tabIds, array_column($tabs, 'id'));
    }

    /**
     * @param string $form
     * @param array<string, mixed> $definition
     */
    #[DataProvider('forms')]
    public function testPromotionsHoldsEveryExtraFieldInItsSection(string $form, array $definition): void
    {
        $tab = $this->promotions($this->resolve('form', $form, $definition)['layout']);

        $this->assertSame('Promotions', $tab['label']);
        $sections = array_column($tab['children'], null, 'id');
        $this->assertSame(
            [
                'nebula_promotions_category_hero',
                'nebula_promotions_product_grid',
                'nebula_promotions_after_grid',
                'nebula_promotions_product_page',
                'nebula_promotions_menu_navigation',
            ],
            array_keys($sections)
        );
        $this->assertSame([], $sections['nebula_promotions_category_hero']['children']);
        $this->assertSame(self::GRID_FIELDS, $sections['nebula_promotions_product_grid']['fields']);
        $this->assertSame(['nebula_bottom_block'], $sections['nebula_promotions_after_grid']['fields']);
        $this->assertSame(
            ['nebula_pdp_band_block', 'nebula_accent_color', 'nebula_gallery_variant'],
            $sections['nebula_promotions_product_page']['fields']
        );
        $this->assertSame(
            ['nebula_subcategory_nav'],
            $sections['nebula_promotions_menu_navigation']['fields']
        );
    }

    /**
     * @param string $form
     * @param array<string, mixed> $definition
     */
    #[DataProvider('forms')]
    public function testAnotherModuleAddsItsFieldsToASection(string $form, array $definition): void
    {
        $tab = $this->promotions($this->resolve('form', $form, $definition, self::PRO_FIELDS)['layout']);
        $sections = array_column($tab['children'], null, 'id');

        $this->assertSame(
            ['nebula_subcategory_nav', 'nebula_menu_text', 'nebula_menu_label'],
            $sections['nebula_promotions_menu_navigation']['fields']
        );
    }

    public function testAnAddedFieldTheViewAlreadyListsKeepsTheTabOut(): void
    {
        $definition = self::tabbed();
        $definition['layout'][0]['children'][1]['children'][0]['fields'][] = 'nebula_menu_label';

        $tabs = $this->tabs($this->resolve('form', 'catalog_category_edit_refresh', $definition, self::PRO_FIELDS)['layout']);

        $this->assertNotContains('nebula_promotions_tab', array_column($tabs, 'id'));
    }

    /**
     * @param string $form
     * @param array<string, mixed> $definition
     */
    #[DataProvider('forms')]
    public function testMagentosFieldsStayWhereTheyAre(string $form, array $definition): void
    {
        $before = $this->listed($definition['layout']);
        $result = $this->resolve('form', $form, $definition);
        $promotions = $this->listed([$this->promotions($result['layout'])]);

        $this->assertSame([], array_diff($promotions, [
            ...self::GRID_FIELDS,
            'nebula_bottom_block',
            'nebula_pdp_band_block',
            'nebula_accent_color',
            'nebula_gallery_variant',
            'nebula_subcategory_nav',
        ]));
        $this->assertSame($before, array_values(array_diff($this->listed($result['layout']), $promotions)));
    }

    /**
     * @param string $form
     * @param array<string, mixed> $definition
     */
    #[DataProvider('forms')]
    public function testPromotionsDrawsEachStorefrontSlot(string $form, array $definition): void
    {
        $tab = $this->promotions($this->resolve('form', $form, $definition)['layout']);
        $sections = array_column($tab['children'], null, 'id');

        $this->assertSame(
            [
                ['title' => 'Grid band'] + CategoryFieldPlacements::GRID_BAND,
                ['title' => 'Grid tile'] + CategoryFieldPlacements::GRID_TILE,
            ],
            $sections['nebula_promotions_product_grid']['placements']
        );
        $this->assertSame(
            [['title' => 'Bottom block'] + CategoryFieldPlacements::BOTTOM_BLOCK],
            $sections['nebula_promotions_after_grid']['placements']
        );
        $this->assertSame(
            [['title' => 'Product page band'] + CategoryFieldPlacements::PDP_BAND],
            $sections['nebula_promotions_product_page']['placements']
        );
    }

    public function testTheLegacyTilePositionIsReadOnlyAndSaysItIsReplaced(): void
    {
        $result = $this->resolve('form', 'catalog_category_edit', self::standard());

        $field = $result['overrides']['fields']['nebula_grid_tile_position'];
        $this->assertTrue($field['readonly']);
        $this->assertSame(
            'Replaced by Grid Editorial Tile Row. Kept only so existing values stay visible.',
            $field['note']
        );
    }

    public function testAViewsOwnNoteIsKept(): void
    {
        $definition = self::standard() + ['overrides' => ['fields' => ['nebula_grid_tile_position' => ['note' => '']]]];

        $result = $this->resolve('form', 'catalog_category_edit', $definition);

        $this->assertSame('', $result['overrides']['fields']['nebula_grid_tile_position']['note']);
        $this->assertTrue($result['overrides']['fields']['nebula_grid_tile_position']['readonly']);
    }

    public function testFieldsAViewAlreadyListsAreNotAddedAgain(): void
    {
        $once = $this->resolve('form', 'catalog_category_edit_refresh', self::tabbed());
        $twice = $this->resolve('form', 'catalog_category_edit_refresh', $once);

        $this->assertSame($once, $twice);
    }

    public function testWithoutProEveryProAttributeIsDisabledWithAProNote(): void
    {
        $fields = $this->resolve('form', 'catalog_category_edit', self::standard(), [], false)['overrides']['fields'];

        foreach (ProTier::CATEGORY_ATTRIBUTES as $code) {
            $this->assertTrue($fields[$code]['disabled'], $code);
            $this->assertSame('Available with Nebula NFT Pro.', $fields[$code]['note'], $code);
        }
        $this->assertArrayNotHasKey('nebula_bottom_block', $fields);
    }

    public function testWithProNoAttributeIsDisabled(): void
    {
        $fields = $this->resolve('form', 'catalog_category_edit', self::standard())['overrides']['fields'];

        $this->assertSame([], array_filter(array_column($fields, 'disabled')));
    }

    public function testOtherFormsAreLeftAlone(): void
    {
        $this->assertSame(self::tabbed(), $this->resolve('form', 'catalog_product_edit', self::tabbed()));
        $this->assertSame(self::tabbed(), $this->resolve('grid', 'catalog_category_edit_unified', self::tabbed()));
    }

    /**
     * @param string $type
     * @param string $id
     * @param array<string, mixed> $definition
     * @param array<string, array<string, string>> $sectionFields
     * @param bool $pro
     * @return array<string, mixed>
     */
    private function resolve(string $type, string $id, array $definition, array $sectionFields = [], bool $pro = true): array
    {
        $edition = $this->createStub(Edition::class);
        $edition->method('isPro')->willReturn($pro);

        return (new CategoryFormFields($edition, $sectionFields))->afterResolve(
            $this->createStub(DefinitionResolverInterface::class),
            $definition,
            $type,
            $id
        );
    }

    /**
     * @param array<int, mixed> $nodes
     * @return array<int, mixed>
     */
    private function tabs(array $nodes): array
    {
        foreach ($nodes as $node) {
            if (($node['type'] ?? '') === 'tabs') {
                return $node['children'];
            }
        }
        $this->fail('No tabs node.');
    }

    /**
     * @param array<int, mixed> $nodes
     * @return array<string, mixed>
     */
    private function promotions(array $nodes): array
    {
        return array_column($this->tabs($nodes), null, 'id')['nebula_promotions_tab'];
    }

    /**
     * @param array<int, mixed> $nodes
     * @return string[]
     */
    private function listed(array $nodes): array
    {
        $out = [];
        foreach ($nodes as $node) {
            $out = [...$out, ...($node['fields'] ?? []), ...$this->listed($node['children'] ?? [])];
        }

        return $out;
    }

    /**
     * The refreshed and tabbed sidebar views: General, Content and SEO tabs.
     *
     * @return array<string, mixed>
     */
    private static function tabbed(): array
    {
        return ['layout' => [[
            'id' => 'category_edit_tabs',
            'type' => 'tabs',
            'children' => [[
                'id' => 'general_tab',
                'children' => [
                    ['id' => 'general_section', 'type' => 'section', 'fields' => ['name', 'include_in_menu']],
                    ['id' => 'display_settings_section', 'type' => 'section', 'children' => [
                        ['type' => 'fields', 'fields' => ['display_mode', 'is_anchor']],
                    ]],
                ],
            ], [
                'id' => 'content_tab',
                'children' => [
                    ['id' => 'content_section', 'type' => 'section', 'fields' => ['description', 'image', 'landing_page']],
                    ['id' => 'design_section', 'type' => 'section', 'fields' => ['page_layout', 'custom_layout_update']],
                ],
            ], [
                'id' => 'seo_tab',
                'children' => [['id' => 'seo_section', 'type' => 'section', 'fields' => ['url_key']]],
            ]],
        ]]];
    }

    /**
     * The unified view: General and Content above, the rest in tabs.
     *
     * @return array<string, mixed>
     */
    private static function unified(): array
    {
        return ['layout' => [
            ['id' => 'general_section', 'type' => 'section', 'fields' => ['name', 'include_in_menu']],
            ['id' => 'content_section', 'type' => 'section', 'fields' => ['description', 'image', 'landing_page']],
            [
                'id' => 'category_unified_tabs',
                'type' => 'tabs',
                'children' => [
                    ['id' => 'products_tab', 'children' => [['id' => 'products_section', 'type' => 'section']]],
                    ['id' => 'design_tab', 'children' => [
                        ['id' => 'design_section', 'type' => 'section', 'fields' => ['page_layout']],
                    ]],
                ],
            ],
        ]];
    }

    /**
     * The standard view: two columns, then Products and Design tabs.
     *
     * @return array<string, mixed>
     */
    private static function standard(): array
    {
        return ['layout' => [[
            'type' => 'row',
            'children' => [[
                'type' => 'column',
                'children' => [
                    ['type' => 'section', 'label' => 'General', 'fields' => ['name', 'include_in_menu']],
                    ['type' => 'section', 'label' => 'Content', 'fields' => ['description', 'image', 'landing_page']],
                ],
            ], [
                'type' => 'column',
                'children' => [[
                    'type' => 'section',
                    'label' => 'Display Settings',
                    'children' => [['type' => 'fields', 'fields' => ['display_mode', 'is_anchor']]],
                ]],
            ]],
        ], [
            'type' => 'tabs',
            'children' => [
                ['id' => 'products_tab', 'label' => 'Products in Category'],
                ['id' => 'design_tab', 'label' => 'Design', 'groups' => ['custom-design']],
            ],
        ]]];
    }
}
