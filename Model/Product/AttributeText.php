<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute;

/**
 * Product attribute values as plain display text, for attributes a merchant names by code in config.
 *
 * Select and multiselect values resolve through the attribute's full option list, which the source
 * model caches per store, so a listing of many products costs no query per product. Core's
 * frontend model would ask the database for every value it renders. A weight attribute reads with
 * the store's weight unit.
 */
class AttributeText
{
    /** @var array<string, array<string, string>> */
    private array $optionLabels = [];

    public function __construct(
        private readonly EavConfig $eavConfig,
        private readonly WeightFormatter $weightFormatter
    ) {
    }

    /**
     * Split a comma or whitespace separated list of attribute codes.
     *
     * @param string $value
     * @return list<string>
     */
    public function codes(string $value): array
    {
        return array_values(array_unique(array_filter(preg_split('/[\s,]+/', trim($value)) ?: [])));
    }

    /**
     * Resolve a product attribute by code; an unknown code resolves to null so a typo hides that part.
     *
     * @param string $code
     * @return Attribute|null
     */
    public function attribute(string $code): ?Attribute
    {
        if ($code === '') {
            return null;
        }
        $attribute = $this->eavConfig->getAttribute(Product::ENTITY, $code);

        return $attribute instanceof Attribute && $attribute->getId() ? $attribute : null;
    }

    /**
     * The attribute's label for the current store view.
     *
     * @param Attribute $attribute
     * @return string
     */
    public function label(Attribute $attribute): string
    {
        return trim((string) ($attribute->getStoreLabel() ?: $attribute->getFrontendLabel()));
    }

    /**
     * The attribute's display value as plain text: option ids resolve to store labels, and a
     * multiselect joins its labels with a comma.
     *
     * @param Product $product
     * @param Attribute $attribute
     * @return string
     */
    public function text(Product $product, Attribute $attribute): string
    {
        $raw = $product->getData((string) $attribute->getAttributeCode());
        if ($raw === null || $raw === '' || $raw === false) {
            return '';
        }
        if ($attribute->getFrontendInput() === 'weight') {
            return $this->weightFormatter->format($raw);
        }
        if (in_array($attribute->getFrontendInput(), ['select', 'multiselect'], true) && $attribute->usesSource()) {
            $labels = $this->optionLabels($attribute);
            $ids = is_array($raw) ? $raw : explode(',', (string) $raw);
            $value = array_values(array_filter(array_map(
                static fn ($id): string => $labels[trim((string) $id)] ?? '',
                $ids
            )));
        } else {
            $value = $attribute->getFrontend()->getValue($product);
        }
        if (is_array($value)) {
            $value = implode(', ', $value);
        }

        return trim(strip_tags((string) $value));
    }

    /**
     * The attribute's display values as a list: one per selected option, or a text value split on commas.
     *
     * @param Product $product
     * @param Attribute $attribute
     * @return list<string>
     */
    public function values(Product $product, Attribute $attribute): array
    {
        $raw = $product->getData((string) $attribute->getAttributeCode());
        if ($raw === null || $raw === '' || $raw === false) {
            return [];
        }
        if (in_array($attribute->getFrontendInput(), ['select', 'multiselect'], true) && $attribute->usesSource()) {
            $labels = $this->optionLabels($attribute);
            $parts = array_map(
                static fn ($id): string => $labels[trim((string) $id)] ?? '',
                is_array($raw) ? $raw : explode(',', (string) $raw)
            );
        } else {
            $value = $attribute->getFrontend()->getValue($product);
            $parts = is_array($value) ? $value : explode(',', (string) $value);
        }
        $parts = array_map(static fn ($part): string => trim(strip_tags((string) $part)), $parts);

        return array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
    }

    /**
     * Option id to store label for one attribute, memoised for the request.
     *
     * @param Attribute $attribute
     * @return array<string, string>
     */
    private function optionLabels(Attribute $attribute): array
    {
        $key = $attribute->getAttributeCode() . '@' . $attribute->getStoreId();
        if (!isset($this->optionLabels[$key])) {
            $labels = [];
            foreach ($attribute->getSource()->getAllOptions() as $option) {
                if (isset($option['value']) && $option['value'] !== '' && !is_array($option['value'])) {
                    $labels[(string) $option['value']] = (string) ($option['label'] ?? '');
                }
            }
            $this->optionLabels[$key] = $labels;
        }

        return $this->optionLabels[$key];
    }
}
