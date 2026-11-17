<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\NftCore\Model\FiltersPresentation as Presentation;

/**
 * How the layered filters are presented, for the shop setting.
 */
class FiltersPresentation implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Presentation::AUTO, 'label' => __('Automatic')],
            ['value' => Presentation::SIDEBAR, 'label' => __('Sidebar')],
            ['value' => Presentation::OFFCANVAS, 'label' => __('Off-canvas panel')],
        ];
    }
}
