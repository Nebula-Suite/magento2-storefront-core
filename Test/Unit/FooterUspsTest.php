<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use Nebula\NftCore\ViewModel\FooterBands;
use Nebula\NftCore\ViewModel\FooterUsps;
use Nebula\NftCore\ViewModel\OptionalViewModel;
use PHPUnit\Framework\TestCase;

/**
 * The mega footer keeps its own promises without StoreInfo USPs, and otherwise shows exactly
 * the configured ones, so an emptied list removes the strip.
 */
class FooterUspsTest extends TestCase
{
    public function testAbsentModuleYieldsNull(): void
    {
        self::assertNull($this->footerUsps(null)->items());
    }

    public function testConfiguredRowsWithContentAreKept(): void
    {
        $usps = $this->footerUsps(new class {
            /**
             * @return list<array<string, string>|string>
             */
            public function getFooterUsps(): array
            {
                return [['content' => 'Free shipping', 'icon_name' => 'truck'], ['content' => '  '], 'stray', ['content' => '<strong>Fast</strong>']];
            }
        });

        self::assertSame(['Free shipping', '<strong>Fast</strong>'], $usps->items());
    }

    public function testAnEmptiedListStaysEmpty(): void
    {
        $usps = $this->footerUsps(new class {
            /**
             * @return list<array<string, string>>
             */
            public function getFooterUsps(): array
            {
                return [];
            }
        });

        self::assertSame([], $usps->items());
    }

    public function testAManifestWithoutAnOwnsListDoesNotOwnTheUsps(): void
    {
        $usps = $this->footerUsps(null, ['key' => 'minimal']);

        self::assertFalse($usps->isOwnedBy('minimal'));
    }

    public function testAManifestThatOwnsTheBandDecides(): void
    {
        self::assertTrue($this->footerUsps(null, ['key' => 'shop', 'owns' => ['usps']])->isOwnedBy('columns'));
        self::assertFalse($this->footerUsps(null, ['key' => 'mega', 'owns' => ['info']])->isOwnedBy('mega'));
    }

    /**
     * Builds the view model around a stand-in for the USPs view model.
     *
     * @param object|null $storeUsps Stand-in, or null for an absent module
     * @param array<string, mixed> $manifest The active footer manifest
     * @return FooterUsps
     */
    private function footerUsps(?object $storeUsps, array $manifest = ['key' => 'any']): FooterUsps
    {
        $optional = $this->createStub(OptionalViewModel::class);
        $optional->method('get')->willReturn($storeUsps);

        return new FooterUsps($optional, $this->bands($manifest));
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
