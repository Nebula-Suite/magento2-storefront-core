<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\NftCore\ViewModel\AnnouncementBar;

/**
 * Where the announcement bar's messages sit, for the shop setting.
 */
class BarAlignment implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => AnnouncementBar::CENTER, 'label' => __('Center')],
            ['value' => AnnouncementBar::START, 'label' => __('Left')],
            ['value' => AnnouncementBar::END, 'label' => __('Right')],
            ['value' => AnnouncementBar::SPLIT, 'label' => __('First message left, the rest right')],
        ];
    }
}
