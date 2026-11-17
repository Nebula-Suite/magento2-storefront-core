<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Category\Attribute\Source;

use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Nebula\NftCore\ViewModel\SubcategoryNav as NavViewModel;

/**
 * Options for a category's subcategory nav: follow the shop setting (the default), show, or hide.
 */
class SubcategoryNav extends AbstractSource
{
    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase}>
     */
    public function getAllOptions(): array
    {
        return [
            ['value' => '', 'label' => __('Use shop setting')],
            ['value' => NavViewModel::SHOW, 'label' => __('Show')],
            ['value' => NavViewModel::HIDE, 'label' => __('Hide')],
        ];
    }
}
