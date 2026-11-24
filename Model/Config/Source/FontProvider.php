<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Where the Appearance font fields download a font from.
 */
class FontProvider implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array<string, mixed>>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'fontsource', 'label' => __('Fontsource')],
            ['value' => 'google-fonts', 'label' => __('Google Fonts')],
            ['value' => 'bunny-fonts', 'label' => __('Bunny Fonts')],
            ['value' => 'fontshare', 'label' => __('Fontshare')],
            ['value' => 'local', 'label' => __('Uploaded file')],
        ];
    }
}
