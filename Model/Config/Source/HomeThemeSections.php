<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\NftCore\Model\Home\ThemeSections;

/**
 * The three modes for the theme's own home page sections.
 */
class HomeThemeSections implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => ThemeSections::BUILDER, 'label' => __('Hide when the page has builder content')],
            ['value' => ThemeSections::SHOW, 'label' => __('Always show')],
            ['value' => ThemeSections::HIDE, 'label' => __('Always hide')],
        ];
    }
}
