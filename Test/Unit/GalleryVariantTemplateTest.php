<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Api\Data\ProductInterface;
use Nebula\NftCore\Test\Unit\Support\TierRendering;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The PDP gallery template on every gallery manifest the tier ships. The registry gives each
 * manifest a default `template`, so a variant without its own phtml must still render the generic
 * gallery instead of fetching a file that does not exist (Siteation/nebula-frontend#1322).
 */
final class GalleryVariantTemplateTest extends TestCase
{
    use TierRendering;

    private const GALLERY = 'Magento_Catalog::product/view/gallery.phtml';

    /**
     * @return array<string, array{string}>
     */
    public static function galleryKeys(): array
    {
        $test = new self('galleryKeys');
        $keys = array_column($test->tierVariantRegistry()->all('gallery'), 'key');

        return array_combine($keys, array_map(static fn (string $key): array => [$key], $keys));
    }

    #[DataProvider('galleryKeys')]
    public function testRendersWithoutException(string $key): void
    {
        $themeConfig = $this->tierThemeConfig(['nebula_nft/components/gallery_variant' => $key]);
        $own = self::templateExists($themeConfig->variantTemplate('gallery', $key));

        $html = $this->renderTemplate(self::GALLERY, [
            'theme_config' => $themeConfig,
            'gallery_data' => null,
            'product' => $this->createStub(ProductInterface::class),
        ]);

        $own
            ? $this->assertStringContainsString('<!-- fetched:', $html)
            : $this->assertStringContainsString('gallery-empty', $html);
    }

    /**
     * @param string $template
     * @return bool
     */
    private static function templateExists(string $template): bool
    {
        [$module, $path] = explode('::', $template, 2) + ['', ''];

        return is_file(self::themeDir() . '/' . $module . '/templates/' . $path)
            || is_file(dirname(__DIR__, 3) . '/magento2-nft-pro/view/frontend/templates/' . $path);
    }
}
