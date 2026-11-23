<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Home\ThemeSections;

/**
 * The modes for the demo content on the home page. The builder mode needs the Content Builder, so Free offers two.
 */
class HomeThemeSections implements OptionSourceInterface
{
    public function __construct(
        private readonly Edition $edition
    ) {
    }

    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        $options = [
            ['value' => ThemeSections::SHOW, 'label' => __('Show demo content')],
            ['value' => ThemeSections::HIDE, 'label' => __('Hide demo content')],
        ];

        if ($this->edition->isPro()) {
            array_unshift($options, [
                'value' => ThemeSections::BUILDER,
                'label' => __('Hide when the home page has Content Builder content'),
            ]);
        }

        return $options;
    }
}
