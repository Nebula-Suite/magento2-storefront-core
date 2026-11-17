<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\NftCore\ViewModel\ThemeConfig;

/**
 * How the header search opens behind its icon, for the shop setting.
 */
class HeaderSearchLayout implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => ThemeConfig::SEARCH_LAYOUT_SHEET, 'label' => __('Compact sheet under the icon')],
            ['value' => ThemeConfig::SEARCH_LAYOUT_PANEL, 'label' => __('Header wide panel')],
        ];
    }
}
