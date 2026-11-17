<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The review form template decides on the disclosure through the catalog_config argument, so
 * both layout paths (theme XML and the generated NFT layout JSON) must hand it to the block.
 */
final class ReviewFormLayoutTest extends TestCase
{
    private const VIEW_MODEL = 'Nebula\NftCore\ViewModel\CatalogConfig';

    public function testTheJsonLayoutBindsCatalogConfigToTheReviewForm(): void
    {
        $json = (string) file_get_contents(dirname(__DIR__, 2) . '/view/frontend/nft-layout/catalog_product_view.json');
        $layout = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $block = $this->findBlock($layout, 'product.review.form');

        $this->assertSame(self::VIEW_MODEL, $block['arguments']['catalog_config']['value'] ?? null);
    }

    public function testTheThemeXmlBindsCatalogConfigToTheReviewForm(): void
    {
        $xml = (string) file_get_contents(
            dirname(__DIR__, 3) . '/magento2-theme-frontend-nft/Magento_Catalog/layout/catalog_product_view.xml'
        );

        $this->assertMatchesRegularExpression(
            '~name="product\.review\.form".*?name="catalog_config"[^>]*>' . preg_quote(self::VIEW_MODEL, '~') . '<~s',
            $xml
        );
    }

    public function testTheJsonLayoutGatesTheReviewBlocksOnTheReviewSwitch(): void
    {
        $json = (string) file_get_contents(dirname(__DIR__, 2) . '/view/frontend/nft-layout/catalog_product_view.json');
        $layout = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        foreach (['product.info.product_additional_data', 'product.review.form'] as $name) {
            $this->assertSame('catalog/review/active', $this->findBlock($layout, $name)['ifconfig'] ?? null, $name);
        }
    }

    public function testTheThemeXmlGatesTheReviewBlocksOnTheReviewSwitch(): void
    {
        $xml = (string) file_get_contents(
            dirname(__DIR__, 3) . '/magento2-theme-frontend-nft/Magento_Catalog/layout/catalog_product_view.xml'
        );

        foreach (['product.info.product_additional_data', 'product.review.form'] as $name) {
            $this->assertMatchesRegularExpression(
                '~<block name="' . preg_quote($name, '~') . '"[^>]*ifconfig="catalog/review/active"~',
                $xml,
                $name
            );
        }
    }

    /**
     * @param array<mixed> $node
     * @return array<string, mixed>|null
     */
    private function findBlock(array $node, string $name): ?array
    {
        if (($node['name'] ?? null) === $name) {
            return $node;
        }
        foreach ($node as $child) {
            if (is_array($child) && ($found = $this->findBlock($child, $name)) !== null) {
                return $found;
            }
        }

        return null;
    }
}
