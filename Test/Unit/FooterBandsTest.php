<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Nebula\StorefrontCore\Model\Variant\Registry as VariantRegistry;
use Nebula\StorefrontCore\ViewModel\FooterBands;
use PHPUnit\Framework\TestCase;

/**
 * A footer variant's manifest says which separate footer bands it renders itself, so a child
 * theme's variant with its own contact data, menus or payment marks does not show them twice.
 * Without an `owns` list a variant owns no band, the shipped manifests included.
 */
final class FooterBandsTest extends TestCase
{
    public function testWithoutAnOwnsListAVariantOwnsNothing(): void
    {
        $bands = $this->bands(['key' => 'any']);

        foreach ([FooterBands::MENUS, FooterBands::INFO, FooterBands::PAYMENTS, FooterBands::USPS] as $band) {
            self::assertFalse($bands->owns($band, 'any'));
        }
    }

    public function testTheThemeColumnsManifestOwnsTheMenus(): void
    {
        $manifest = $this->shippedManifest('magento2-theme-storefront/Magento_Theme/templates/variants/footer/columns.json');
        $bands = $this->bands($manifest);

        self::assertTrue($bands->owns('menus', 'columns'));
        self::assertFalse($bands->owns('usps', 'columns'));
        self::assertFalse($bands->owns('info', 'columns'));
    }

    public function testAnOwnsListDeclaresTheBands(): void
    {
        $bands = $this->bands(['key' => 'shop', 'owns' => ['info', 'payments']]);

        self::assertTrue($bands->owns('info', 'shop'));
        self::assertTrue($bands->owns('payments', 'shop'));
        self::assertFalse($bands->owns('menus', 'shop'));
        self::assertFalse($bands->owns('usps', 'shop'));
    }

    public function testAMalformedOwnsListOwnsNothing(): void
    {
        self::assertFalse($this->bands(['key' => 'mega', 'owns' => 'menus'])->owns('menus', 'mega'));
        self::assertFalse($this->bands(['key' => 'mega', 'owns' => [['info']]])->owns('info', 'mega'));
        self::assertFalse($this->bands(['key' => 'mega', 'owns' => ['menus', 7]])->owns('menus', 'mega'));
    }

    public function testAnUnknownVariantOwnsNothing(): void
    {
        self::assertFalse($this->bands(null)->owns('menus', 'gone'));
    }

    /**
     * @param array<string, mixed>|null $manifest The active footer manifest, or null when unknown
     * @return FooterBands
     */
    private function bands(?array $manifest): FooterBands
    {
        $variants = $this->createStub(VariantRegistry::class);
        $variants->method('get')->willReturn($manifest);

        return new FooterBands($variants);
    }

    /**
     * A manifest as the package ships it.
     *
     * @param string $path Path under src/
     * @return array<string, mixed>
     */
    private function shippedManifest(string $path): array
    {
        $file = dirname(__DIR__, 3) . '/' . $path;
        $this->assertFileExists($file);

        return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }
}
