<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\NftCore\ViewModel\ThemeConfig;

/**
 * How the header account menu and mini cart open, for the shop setting.
 */
class HeaderPanelDisplay implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => ThemeConfig::PANEL_DISPLAY_POPOVER, 'label' => __('Popover under the icon')],
            ['value' => ThemeConfig::PANEL_DISPLAY_SIDE, 'label' => __('Side panel')],
        ];
    }
}
