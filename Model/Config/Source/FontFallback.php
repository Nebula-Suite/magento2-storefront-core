<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * The generic family a font field falls back to while the font loads.
 */
class FontFallback implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'sans-serif', 'label' => __('Sans serif')],
            ['value' => 'serif', 'label' => __('Serif')],
            ['value' => 'monospace', 'label' => __('Monospace')],
        ];
    }
}
