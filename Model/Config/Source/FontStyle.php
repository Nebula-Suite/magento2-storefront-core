<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Font styles a font field downloads.
 */
class FontStyle implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'normal', 'label' => __('Normal')],
            ['value' => 'italic', 'label' => __('Italic')],
        ];
    }
}
