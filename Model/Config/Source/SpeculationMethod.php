<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Speculation Rules method options (Stores > Config > Nebula NFT > Performance).
 */
class SpeculationMethod implements OptionSourceInterface
{
    public const OFF = '';
    public const PREFETCH = 'prefetch';
    public const PRERENDER = 'prerender';

    /**
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::OFF, 'label' => __('Off')],
            ['value' => self::PREFETCH, 'label' => __('Prefetch (fetch document early)')],
            ['value' => self::PRERENDER, 'label' => __('Prerender (fully render early)')],
        ];
    }
}
