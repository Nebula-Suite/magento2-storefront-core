<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\NftCore\Block\Product\ProductList\SameCategory;

/**
 * When the product page shows its "More from <category>" strip. The stored values extend the
 * former Yes/No flag, so a shop that had it on keeps showing it always.
 */
class SameCategoryStrip implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => SameCategory::MODE_OFF, 'label' => __('No')],
            ['value' => SameCategory::MODE_ALWAYS, 'label' => __('Yes, always')],
            ['value' => SameCategory::MODE_FALLBACK, 'label' => __('Only when the product has no related products')],
        ];
    }
}
