<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Swatches\Helper\Data as SwatchHelper;
use Magento\Swatches\Helper\Media as SwatchMedia;
use Nebula\NftCore\Model\QtyLeft;

/**
 * Swatch JSON contract (Option A).
 *
 * Merges the configurable jsonConfig (attribute and option labels) with the
 * swatch jsonSwatchConfig (swatch type and value per option) into one typed
 * structure the PDP template renders as visual swatches or a select.
 *
 * Per attribute shape:
 *   {
 *     id, label,
 *     inputType: 'visual' | 'text' | 'dropdown',
 *     isSwatch: bool,            // render swatch buttons vs a select
 *     options: [{ id, label, swatchType: 'color'|'image'|'text', swatchValue }]
 *   }
 */
class SwatchData implements ArgumentInterface
{
    public function __construct(
        private readonly SwatchMedia $swatchMedia,
        private readonly QtyLeft $qtyLeft,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly SwatchHelper $swatchHelper,
        private readonly EavConfig $eavConfig
    ) {
    }

    /**
     * Per-variant low-stock messages, keyed by simple product id.
     *
     * Powers the InventoryConfigurableProductFrontendUi "Only N left" line: for each variant,
     * a pre-translated message when what can still be sold is above 0 and at or below the
     * configured low-stock threshold. The count is core's own (QtyLeft), printed as core prints
     * it (2.5, not 2). The PDP merges this into the nftConfigurable payload so the line updates
     * as the shopper picks a variant.
     *
     * @param Product[] $variants the configurable's allowed variants (getAllowProducts)
     * @return array<int|string,string> simpleId => "Only N left"
     */
    public function lowStockMap(array $variants): array
    {
        $threshold = (float) $this->scopeConfig->getValue(
            'cataloginventory/options/stock_threshold_qty',
            ScopeInterface::SCOPE_STORE
        );
        if ($threshold <= 0) {
            return [];
        }

        $map = [];
        foreach ($variants as $variant) {
            $left = $this->qtyLeft->get($variant);
            if ($left !== null && $left > 0 && $left <= $threshold) {
                $map[$variant->getId()] = (string) __('Only %1 left', $left);
            }
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $jsonConfig decoded getJsonConfig (has attributes/options)
     * @param array<int|string, mixed> $swatchConfig decoded getJsonSwatchConfig, keyed by attribute id
     *                                               (numeric, so PHP stores those keys as ints)
     * @return array<int|string, array<string, mixed>>
     */
    public function build(array $jsonConfig, array $swatchConfig): array
    {
        $attributes = $jsonConfig['attributes'] ?? [];
        $result = [];

        foreach ($attributes as $attrId => $attribute) {
            $swatchAttr = $swatchConfig[$attrId] ?? [];
            $additional = isset($swatchAttr['additional_data'])
                ? (json_decode((string) $swatchAttr['additional_data'], true) ?: [])
                : [];
            $inputType = $additional['swatch_input_type'] ?? 'dropdown';
            $isSwatch = $inputType === 'visual' || $inputType === 'text';
            $missing = $isSwatch ? $this->missingSwatches($attrId, $attribute['options'] ?? [], $swatchAttr) : [];

            $options = [];
            foreach ($attribute['options'] ?? [] as $option) {
                $optionId = (string) $option['id'];
                $swatch = $swatchAttr[$optionId] ?? $missing[$optionId] ?? null;
                $options[] = $this->mapOption($optionId, (string) $option['label'], $swatch);
            }

            $result[$attrId] = [
                'id' => $attrId,
                'label' => $attribute['label'] ?? '',
                'inputType' => $inputType,
                'isSwatch' => $isSwatch,
                'options' => $options,
            ];
        }

        return $result;
    }

    /**
     * Swatch values for the options core left out of jsonSwatchConfig.
     *
     * Core only sends swatches for options an allowed (in stock) child carries, but jsonConfig
     * lists every option, and NFT renders a sold-out one as unavailable. Without its own swatch
     * it would fall back to a text chip among colour dots.
     *
     * Rows come back raw, so an image path is turned into a URL here, as core does for the
     * options it sends.
     *
     * The lookup asks for the attribute's whole option set. Core's helper keeps every row for the
     * request, so on a listing the next card with a different sold-out option makes no query.
     *
     * @param int|string $attrId attribute id the options belong to
     * @param array<int, array<string, mixed>> $options jsonConfig options of one attribute
     * @param array<int|string, mixed> $swatchAttr jsonSwatchConfig entry of that attribute
     * @return array<string, array<string, mixed>> optionId => swatch row (type, value)
     */
    private function missingSwatches(int|string $attrId, array $options, array $swatchAttr): array
    {
        $ids = [];
        foreach ($options as $option) {
            if (!isset($swatchAttr[(string) $option['id']])) {
                $ids[] = (string) $option['id'];
            }
        }
        if ($ids === []) {
            return [];
        }

        $lookup = array_values(array_unique([...$this->attributeOptionIds($attrId), ...$ids]));
        $found = array_intersect_key($this->swatchHelper->getSwatchesByOptionsId($lookup), array_flip($ids));

        $swatches = [];
        foreach ($found as $optionId => $swatch) {
            if (($swatch['type'] ?? '') === '2' && !empty($swatch['value'])) {
                $swatch['value'] = $this->swatchMedia->getSwatchAttributeImage('swatch_image', $swatch['value']);
            }
            $swatches[(string) $optionId] = $swatch;
        }

        return $swatches;
    }

    /**
     * Every option id of an attribute, from the source model core already caches per request.
     *
     * @param int|string $attrId
     * @return string[]
     */
    private function attributeOptionIds(int|string $attrId): array
    {
        try {
            $attribute = $this->eavConfig->getAttribute(Product::ENTITY, $attrId);
            $options = $attribute instanceof AbstractAttribute && $attribute->usesSource()
                ? $attribute->getSource()->getAllOptions()
                : [];
        } catch (LocalizedException) {
            return [];
        }

        $ids = array_map(static fn (array $option): string => (string) ($option['value'] ?? ''), $options);

        return array_values(array_filter($ids, static fn (string $id): bool => $id !== ''));
    }

    /**
     * @param array<string, mixed>|null $swatch
     * @return array<string, mixed>
     */
    private function mapOption(string $optionId, string $label, ?array $swatch): array
    {
        $type = $swatch['type'] ?? '0';
        $value = $swatch['value'] ?? '';

        if ($type === '1') {
            $swatchType = 'color';
            $swatchValue = $value;
        } elseif ($type === '2') {
            $swatchType = 'image';
            $swatchValue = $value;
        } else {
            $swatchType = 'text';
            $swatchValue = $value !== '' ? $value : $label;
        }

        return [
            'id' => $optionId,
            'label' => $label,
            'swatchType' => $swatchType,
            'swatchValue' => $swatchValue,
        ];
    }
}
