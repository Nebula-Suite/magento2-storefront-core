<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\NftCore\Model\BundleLayout as Layout;

/**
 * The three bundle page layouts, for the shop setting and the product field.
 */
class BundleLayout implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Layout::A, 'label' => __('A: summary under the gallery')],
            ['value' => Layout::B, 'label' => __('B: hero, then a full-width builder')],
            ['value' => Layout::C, 'label' => __('C: steps beside the gallery')],
        ];
    }
}
