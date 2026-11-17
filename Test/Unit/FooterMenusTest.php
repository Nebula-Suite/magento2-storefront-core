<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\UrlInterface;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use Nebula\NftCore\ViewModel\FooterBands;
use Nebula\NftCore\ViewModel\FooterMenus;
use Nebula\NftCore\ViewModel\OptionalViewModel;
use PHPUnit\Framework\TestCase;

/**
 * The columns and mega footers must keep their own links when Store Menus is
 * absent, and otherwise split its menus into columns and a legal row.
 */
class FooterMenusTest extends TestCase
{
    public function testAbsentMenusModuleYieldsNothing(): void
    {
        $menus = $this->footerMenus(null);

        self::assertSame([], $menus->columns());
        self::assertSame([], $menus->legal());
    }

    public function testLegalMenuIsSplitFromTheColumns(): void
    {
        $menus = $this->footerMenus(new class {
            /** @var array<string, list<array<string, string>>> */
            private array $rows = [
                'about' => [['url' => 'about-us', 'text' => 'About us'], ['url' => 'https://example.org/', 'text' => 'Partner']],
                'services' => [],
                'legal' => [['url' => 'privacy', 'text' => 'Privacy'], ['url' => '', 'text' => 'No link']],
                'custom_1' => [['url' => 'blog', 'text' => 'Blog']],
            ];

            /**
             * @param string $id
             * @return list<array<string, string>>
             */
            public function getMenu($id): array
            {
                return $this->rows[$id] ?? [];
            }

            /**
             * @param string $id
             * @return string
             */
            public function getMenuHeading($id): string
            {
                return ucfirst($id);
            }

            /**
             * @param string $route
             * @return string
             */
            public function getUrl($route = ''): string
            {
                return str_starts_with($route, 'https') ? $route : 'https://shop.test/' . $route;
            }

            /**
             * @param string $url
             * @param string $baseUrl
             * @return bool
             */
            public function isExternal($url, $baseUrl): bool
            {
                return str_starts_with($url, 'https') && !str_starts_with($url, $baseUrl);
            }
        });

        self::assertSame(['About', 'Custom_1'], array_column($menus->columns(), 'heading'));
        self::assertSame(
            [
                ['label' => 'About us', 'url' => 'https://shop.test/about-us', 'external' => false],
                ['label' => 'Partner', 'url' => 'https://example.org/', 'external' => true],
            ],
            $menus->columns()[0]['links']
        );
        self::assertSame([['label' => 'Privacy', 'url' => 'https://shop.test/privacy', 'external' => false]], $menus->legal());
    }

    public function testAManifestWithoutAnOwnsListDoesNotOwnTheMenus(): void
    {
        $menus = $this->footerMenus(null, ['key' => 'simple']);

        self::assertFalse($menus->isOwnedBy('simple'));
    }

    public function testAManifestThatOwnsTheBandDecides(): void
    {
        self::assertTrue($this->footerMenus(null, ['key' => 'shop', 'owns' => ['menus']])->isOwnedBy('simple'));
        self::assertFalse($this->footerMenus(null, ['key' => 'mega', 'owns' => ['info']])->isOwnedBy('mega'));
    }

    /**
     * Builds the view model around a stand-in for the menus view model.
     *
     * @param object|null $storeMenus Stand-in, or null for an absent module
     * @param array<string, mixed> $manifest The active footer manifest
     * @return FooterMenus
     */
    private function footerMenus(?object $storeMenus, array $manifest = ['key' => 'any']): FooterMenus
    {
        $optional = $this->createStub(OptionalViewModel::class);
        $optional->method('get')->willReturn($storeMenus);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getBaseUrl')->willReturn('https://shop.test/');

        return new FooterMenus($optional, $url, $this->bands($manifest));
    }

    /**
     * Ownership backed by a registry that serves one manifest for every variant key.
     *
     * @param array<string, mixed> $manifest The active footer manifest
     * @return FooterBands
     */
    private function bands(array $manifest): FooterBands
    {
        $variants = $this->createStub(VariantRegistry::class);
        $variants->method('get')->willReturn($manifest);

        return new FooterBands($variants);
    }
}
