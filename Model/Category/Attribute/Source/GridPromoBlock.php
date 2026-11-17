<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Category\Attribute\Source;

use Magento\Cms\Model\ResourceModel\Block\CollectionFactory;
use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Nebula\NftCore\Model\Category\GridSlot;

/**
 * Options for a category's grid promo: follow the shop setting (the default), no band, or one of
 * the shop's CMS blocks by identifier. A block assigned to several store views is listed once.
 */
class GridPromoBlock extends AbstractSource
{
    protected const NONE_LABEL = 'No promo';

    public function __construct(
        private readonly CollectionFactory $blockCollectionFactory
    ) {
    }

    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase|string}>
     */
    public function getAllOptions(): array
    {
        $options = [
            ['value' => '', 'label' => __('Use shop setting')],
            ['value' => GridSlot::NONE, 'label' => __(static::NONE_LABEL)],
        ];

        $seen = [];
        $collection = $this->blockCollectionFactory->create()->setOrder('title', 'ASC');
        foreach ($collection as $block) {
            $identifier = (string) $block->getIdentifier();
            if ($identifier === '' || isset($seen[$identifier])) {
                continue;
            }
            $seen[$identifier] = true;
            $options[] = ['value' => $identifier, 'label' => sprintf('%s (%s)', $block->getTitle(), $identifier)];
        }

        return $options;
    }
}
