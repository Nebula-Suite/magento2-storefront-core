<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Nebula\NftCore\ViewModel\SplitFormPage as Layout;

/**
 * The two layouts of a split form page (contact, create account, forgot password), for the shop setting.
 */
class SplitFormLayout implements OptionSourceInterface
{
    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => Layout::SINGLE, 'label' => __('Single column: the form only')],
            ['value' => Layout::SPLIT, 'label' => __('Split: story panel beside the form')],
        ];
    }
}
