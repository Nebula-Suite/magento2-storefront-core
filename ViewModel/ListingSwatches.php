<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Swatches\Helper\Data as SwatchHelper;
use Magento\Swatches\Helper\Media as SwatchMedia;

/**
 * Swatches for a product card in the grid (Option A, listing variant).
 *
 * Returns the swatch attributes a configurable product carries, as flat chips. Cards are not
 * interactive variant pickers — selection happens on the PDP — so an attribute that is a plain
 * dropdown rather than a swatch is skipped rather than rendered as an unlabelled square.
 *
 * This used to say text swatches were skipped too, and that "cards show available colours, not
 * the full option matrix". They are not skipped: the loop below admits `visual` and `text` alike,
 * matching Magento's default listing, and the theme's `partials/swatch-group.phtml` renders
 * `swatchType === 'text'` as its own chip shape. The docblock described a decision that was
 * reversed in the code and nowhere else, which is why `ProductCardTest` now holds the three
 * types to their consumers.
 *
 * Per attribute shape:
 *   { code, label, options: [{ label, swatchType: 'color'|'image'|'text', swatchValue }] }
 */
class ListingSwatches implements ArgumentInterface
{
    public function __construct(
        private readonly SwatchHelper $swatchHelper,
        private readonly SwatchMedia $swatchMedia
    ) {
    }

    /**
     * @return array<int,array{code:string,label:string,options:array<int,array{label:string,swatchType:string,swatchValue:string}>}>
     */
    public function forProduct(ProductInterface $product): array
    {
        if ($product->getTypeId() !== 'configurable') {
            return [];
        }

        // getSwatchAttributesAsArray carries the swatch_input_type per attribute
        // (its options are the full store set, so it is used only as a lookup).
        // The product's actually-used options come from the configurable type.
        $swatchMeta = $this->swatchHelper->getSwatchAttributesAsArray($product);
        $used = $product->getTypeInstance()->getConfigurableAttributesAsArray($product);

        $result = [];
        foreach ($used as $attribute) {
            $attributeId = (int) ($attribute['attribute_id'] ?? 0);
            $meta = $swatchMeta[$attributeId] ?? null;
            $inputType = $meta['swatch_input_type'] ?? '';
            // Visual (colour/image) and text (size) swatches both appear on the
            // card, matching Magento's default listing. Dropdown attributes that
            // are not swatches are skipped.
            if (!$meta || ($inputType !== 'visual' && $inputType !== 'text')) {
                continue;
            }

            $values = $attribute['values'] ?? [];
            $optionIds = array_map(static fn ($v) => $v['value_index'], $values);
            $swatches = $this->swatchHelper->getSwatchesByOptionsId($optionIds);

            $options = [];
            foreach ($values as $value) {
                $optionId = $value['value_index'];
                $label = (string) ($value['store_label'] ?? $value['label'] ?? '');
                $swatch = $swatches[$optionId] ?? null;
                $type = $swatch['type'] ?? '0';
                if ($type === '1') {
                    $swatchType = 'color';
                    $swatchValue = (string) ($swatch['value'] ?? '');
                } elseif ($type === '2') {
                    $swatchType = 'image';
                    $swatchValue = ($swatch['value'] ?? '')
                        ? $this->swatchMedia->getSwatchAttributeImage('swatch_image', (string) $swatch['value'])
                        : '';
                } else {
                    // Text swatch (e.g. size): show the configured text or the label.
                    $swatchType = 'text';
                    $swatchValue = ($swatch['value'] ?? '') !== '' ? (string) $swatch['value'] : $label;
                }
                $options[] = [
                    'label' => $label,
                    'swatchType' => $swatchType,
                    'swatchValue' => $swatchValue,
                ];
            }

            if ($options) {
                $result[] = [
                    'code' => (string) ($attribute['attribute_code'] ?? ''),
                    'label' => (string) ($attribute['store_label'] ?? $attribute['frontend_label'] ?? ''),
                    'options' => $options,
                ];
            }
        }

        return $result;
    }
}
