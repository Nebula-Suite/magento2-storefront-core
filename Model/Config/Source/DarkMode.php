<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Default colour-mode options for the NFT theme appearance config.
 */
class DarkMode implements OptionSourceInterface
{
    public const LIGHT = 'light';
    public const DARK = 'dark';
    public const AUTO = 'auto';

    /**
     * @inheritDoc
     *
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::LIGHT, 'label' => __('Light')],
            ['value' => self::DARK, 'label' => __('Dark')],
            ['value' => self::AUTO, 'label' => __('Auto (follow visitor OS preference)')],
        ];
    }
}
