<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Speculation Rules eagerness options — how aggressively the browser preloads
 * matching links (conservative = on click, moderate = on hover, eager and immediate = without
 * interaction).
 */
class SpeculationEagerness implements OptionSourceInterface
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'conservative', 'label' => __('Conservative (on pointer/click down)')],
            ['value' => 'moderate', 'label' => __('Moderate (on hover)')],
            ['value' => 'eager', 'label' => __('Eager (shortly after a link appears)')],
            ['value' => 'immediate', 'label' => __('Immediate (as soon as possible)')],
        ];
    }
}
