<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Nebula\NftCore\Model\Config\Source\FiltersPresentation as Source;
use Nebula\NftCore\Model\FiltersPresentation;
use Nebula\NftCore\Observer\FiltersPresentation as FiltersPresentationObserver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Sidebar or off-canvas layered filters (Siteation/nebula-frontend#943).
 *
 * Filters only reached the page through a sidebar column, so a one column category or search
 * page had none. Automatic keeps the sidebar where the layout has one; the off-canvas setting
 * wins on every layout.
 */
class FiltersPresentationTest extends TestCase
{
    private const HANDLES = [
        'catalog_category_view_type_layered' => 'nft_filters_offcanvas_category',
        'catalogsearch_result_index' => 'nft_filters_offcanvas_search',
    ];

    /**
     * @return array<string, array{0: mixed, 1: string, 2: string}>
     */
    public static function resolutions(): array
    {
        return [
            'automatic, layout from xml' => ['auto', '', FiltersPresentation::SIDEBAR],
            'automatic, left sidebar' => ['auto', '2columns-left', FiltersPresentation::SIDEBAR],
            'automatic, right sidebar' => ['auto', '2columns-right', FiltersPresentation::SIDEBAR],
            'automatic, three columns' => ['auto', '3columns', FiltersPresentation::SIDEBAR],
            'automatic, one column' => ['auto', '1column', FiltersPresentation::OFFCANVAS],
            'automatic, full width' => ['auto', 'cms-full-width', FiltersPresentation::OFFCANVAS],
            'off-canvas wins on a sidebar layout' => ['offcanvas', '2columns-left', FiltersPresentation::OFFCANVAS],
            'sidebar is kept as set' => ['sidebar', '1column', FiltersPresentation::SIDEBAR],
            'unset reads as automatic' => [null, '1column', FiltersPresentation::OFFCANVAS],
            'unknown reads as automatic' => ['drawer', '', FiltersPresentation::SIDEBAR],
        ];
    }

    #[DataProvider('resolutions')]
    public function testTheSettingAndLayoutResolve(mixed $setting, string $layout, string $expected): void
    {
        self::assertSame($expected, $this->presentation($setting)->resolve($layout));
    }

    public function testTheSourceOffersEveryModeOnce(): void
    {
        $values = array_column((new Source())->toOptionArray(), 'value');

        self::assertSame(FiltersPresentation::AUTO, $values[0], 'the default mode leads the list');
        self::assertEqualsCanonicalizing(FiltersPresentation::MODES, $values);
    }

    public function testAOneColumnCategoryGetsTheOffCanvasHandle(): void
    {
        self::assertSame(
            ['nft_filters_offcanvas_category'],
            $this->handlesAdded('auto', '1column', ['default', 'catalog_category_view', 'catalog_category_view_type_layered'])
        );
    }

    public function testSearchGetsItsOwnHandle(): void
    {
        self::assertSame(
            ['nft_filters_offcanvas_search'],
            $this->handlesAdded('offcanvas', '', ['default', 'catalogsearch_result_index'])
        );
    }

    public function testASidebarPageIsLeftAlone(): void
    {
        self::assertSame([], $this->handlesAdded('auto', '', ['default', 'catalog_category_view_type_layered']));
    }

    public function testAPageWithoutFiltersIsLeftAlone(): void
    {
        self::assertSame([], $this->handlesAdded('offcanvas', '1column', ['default', 'catalog_category_view_type_default']));
    }

    /**
     * @param mixed $setting
     * @return FiltersPresentation
     */
    private function presentation(mixed $setting): FiltersPresentation
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            static fn (string $path): mixed => $path === FiltersPresentation::XML_PATH ? $setting : null
        );

        return new FiltersPresentation($config);
    }

    /**
     * Run the observer for one request and collect the handles it added.
     *
     * @param mixed $setting the store setting
     * @param string $pageLayout the page's own layout
     * @param list<string> $handles the handles already on the page
     * @return list<string>
     */
    private function handlesAdded(mixed $setting, string $pageLayout, array $handles): array
    {
        $added = [];
        $update = $this->createStub(ProcessorInterface::class);
        $update->method('getHandles')->willReturn($handles);
        $update->method('addHandle')->willReturnCallback(
            static function (string $handle) use (&$added, $update): ProcessorInterface {
                $added[] = $handle;
                return $update;
            }
        );
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);
        $pageConfig = $this->createStub(PageConfig::class);
        $pageConfig->method('getPageLayout')->willReturn($pageLayout === '' ? null : $pageLayout);

        (new FiltersPresentationObserver($this->presentation($setting), $pageConfig, self::HANDLES))
            ->execute(new Observer(['layout' => $layout]));

        return $added;
    }
}
