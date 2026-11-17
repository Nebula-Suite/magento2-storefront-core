<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Card\CardFieldProviderInterface;
use Nebula\NftCore\Model\Product\AttributeText;

/**
 * Optional attribute lines on a product card: a size line and a badge over the image, each off until the
 * merchant names an attribute under Stores > Configuration > Nebula NFT > Catalog. The brand above the name
 * and the chips below it come from the registered CardFieldProviderInterface providers (NFT Pro registers both).
 *
 * Listing collections select these attributes through Plugin\Catalog\CardFieldAttributes, so the
 * card reads values the collection already loaded.
 */
class CardFields implements ArgumentInterface
{
    private const XML_SIZE_ATTRIBUTE = 'nebula_nft/catalog/card_size_attribute';
    private const XML_BADGE_ATTRIBUTE = 'nebula_nft/catalog/card_badge_attribute';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param AttributeText $attributeText
     * @param array<string, CardFieldProviderInterface> $providers
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly AttributeText $attributeText,
        private readonly array $providers = []
    ) {
    }

    /**
     * The size attribute code, or empty when cards show no size line.
     *
     * @return string
     */
    public function sizeCode(): string
    {
        return $this->known([$this->config(self::XML_SIZE_ATTRIBUTE)])[0] ?? '';
    }

    /**
     * The badge attribute code, or empty when cards show no badge.
     *
     * @return string
     */
    public function badgeCode(): string
    {
        return $this->known([$this->config(self::XML_BADGE_ATTRIBUTE)])[0] ?? '';
    }

    /**
     * Every attribute code the card reads, for the listing collection to select.
     *
     * @return list<string>
     */
    public function attributeCodes(): array
    {
        return array_values(array_unique(array_filter(
            [...$this->providerCodes(), $this->sizeCode(), $this->badgeCode()],
            static fn (string $code): bool => $code !== ''
        )));
    }

    /**
     * A cache key part that changes whenever the card fields change.
     *
     * @return string
     */
    public function cacheKey(): string
    {
        $keys = array_map(static fn (CardFieldProviderInterface $provider): string => $provider->cacheKey(), $this->providers);

        return implode(',', [...array_values($keys), $this->sizeCode(), $this->badgeCode()]);
    }

    /**
     * The card's attribute lines for one product; a part without a value is empty.
     *
     * @param Product $product
     * @return array{brand: string, chips: list<array{code: string, label: string, value: string}>, size: array{label: string, value: string}, badge: string}
     */
    public function forProduct(Product $product): array
    {
        $fields = ['brand' => '', 'chips' => [], 'size' => ['label' => '', 'value' => ''], 'badge' => ''];

        foreach ($this->providers as $provider) {
            foreach (array_intersect_key($provider->fieldsFor($product), array_flip(CardFieldProviderInterface::FIELDS)) as $field => $value) {
                $fields[$field] = $value;
            }
        }
        $size = $this->attributeText->attribute($this->sizeCode());
        if ($size) {
            $fields['size'] = ['label' => $this->attributeText->label($size), 'value' => $this->attributeText->text($product, $size)];
        }
        $fields['badge'] = $this->badge($product);

        return $fields;
    }

    /**
     * The badge text over the product's image; empty when no badge attribute is configured or it has no value.
     *
     * @param Product $product
     * @return string
     */
    public function badge(Product $product): string
    {
        $badge = $this->attributeText->attribute($this->badgeCode());

        return $badge ? $this->attributeText->text($product, $badge) : '';
    }

    /**
     * The attribute codes every provider reads.
     *
     * @return list<string>
     */
    private function providerCodes(): array
    {
        $codes = [];
        foreach ($this->providers as $provider) {
            $codes = [...$codes, ...$provider->attributeCodes()];
        }

        return $codes;
    }

    /**
     * Keep the codes that name an existing product attribute; an unknown code would break the collection.
     *
     * @param list<string> $codes
     * @return list<string>
     */
    private function known(array $codes): array
    {
        return array_values(array_filter(
            $codes,
            fn (string $code): bool => $this->attributeText->attribute($code) !== null
        ));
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
