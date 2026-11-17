<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Product\AttributeText;
use Nebula\NftCore\Model\Product\HeadingProviderInterface;

/**
 * The product page heading around the name: the brand line above it and the availability text, read from
 * the settings under Stores > Configuration > Nebula NFT > Catalog. The eyebrow and key facts come from the
 * heading provider (`HeadingProviderInterface`).
 */
class ProductHeading implements ArgumentInterface
{
    private const XML_BRAND_ATTRIBUTE = 'nebula_nft/catalog/brand_line_attribute';
    private const XML_BRAND_ASIDE = 'nebula_nft/catalog/brand_line_aside';
    public const XML_EYEBROW_DEPTH = 'nebula_nft/catalog/eyebrow_category_depth';
    private const XML_IN_STOCK_TEXT = 'nebula_nft/catalog/in_stock_text';
    private const XML_CARD_IN_STOCK = 'nebula_nft/catalog/show_card_in_stock_text';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param AttributeText $attributeText
     * @param HeadingProviderInterface $headingProvider
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly AttributeText $attributeText,
        private readonly HeadingProviderInterface $headingProvider
    ) {
    }

    /**
     * The brand line shown above the product name.
     *
     * @param Product $product
     * @return string Empty when the eyebrow is not the brand, no attribute is configured or the product has no value.
     */
    public function brand(Product $product): string
    {
        if (!$this->headingProvider->showsBrand()) {
            return '';
        }
        $attribute = $this->attributeText->attribute($this->config(self::XML_BRAND_ATTRIBUTE));

        return $attribute ? $this->attributeText->text($product, $attribute) : '';
    }

    /**
     * The category line shown above the product name instead of the brand.
     *
     * @param Product $product
     * @return array{label: string, url: string, number: string}|null
     */
    public function categoryEyebrow(Product $product): ?array
    {
        return $this->headingProvider->categoryEyebrow($product);
    }

    /**
     * The attribute value shown as a pill at the end of the eyebrow row.
     *
     * @param Product $product
     * @return string
     */
    public function badge(Product $product): string
    {
        return $this->headingProvider->badge($product);
    }

    /**
     * The text shown at the end of the brand line, opposite the brand.
     *
     * @return string Empty when none is configured.
     */
    public function brandAside(): string
    {
        return $this->config(self::XML_BRAND_ASIDE);
    }

    /**
     * The brand as a label and value row for the compact list under the name.
     *
     * @param Product $product
     * @return array{label: string, value: string}|null Null when no brand attribute is configured or the product has no value.
     */
    public function brandRow(Product $product): ?array
    {
        $attribute = $this->attributeText->attribute($this->config(self::XML_BRAND_ATTRIBUTE));
        $value = $attribute ? $this->attributeText->text($product, $attribute) : '';

        return $attribute && $value !== '' ? ['label' => $this->attributeText->label($attribute), 'value' => $value] : null;
    }

    /**
     * Whether configured key facts show as tiles after the short description instead of under the name.
     *
     * @return bool
     */
    public function factsAsTiles(): bool
    {
        return $this->headingProvider->factsAsTiles();
    }

    /**
     * The availability line for a salable product that has no low stock message.
     *
     * @return string Empty when none is configured.
     */
    public function inStockText(): string
    {
        return $this->config(self::XML_IN_STOCK_TEXT);
    }

    /**
     * The availability line for a salable product on a card.
     *
     * @return string Empty unless cards are set to show the In Stock Text.
     */
    public function cardInStockText(): string
    {
        return $this->config(self::XML_CARD_IN_STOCK) === '1' ? $this->inStockText() : '';
    }

    /**
     * Whether the merchant listed fact attributes; without them the theme keeps its built-in facts.
     *
     * @return bool
     */
    public function hasConfiguredFacts(): bool
    {
        return $this->headingProvider->hasConfiguredFacts();
    }

    /**
     * The key facts under the product name.
     *
     * @param Product $product
     * @return list<array{code: string, label: string, value: string}>
     */
    public function facts(Product $product): array
    {
        return $this->headingProvider->facts($product);
    }

    /**
     * The key facts as tiles.
     *
     * @param Product $product
     * @return list<array{code: string, label: string, value: string}>
     */
    public function tileFacts(Product $product): array
    {
        return $this->headingProvider->tileFacts($product);
    }

    /**
     * Read a trimmed store scope config string.
     *
     * @param string $path
     * @return string
     */
    private function config(string $path): string
    {
        return trim((string) $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE));
    }
}
