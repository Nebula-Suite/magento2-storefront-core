<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Category\Attribute\Source;

/**
 * Options for a category's editorial grid tile: no tile, or any number of CMS blocks. It is a
 * multiselect, where nothing picked follows the shop setting, so there is no option for that.
 */
class GridTileBlock extends GridPromoBlock
{
    protected const NONE_LABEL = 'No tile';

    /**
     * @inheritDoc
     *
     * @return array<int, array{value: string, label: \Magento\Framework\Phrase|string}>
     */
    public function getAllOptions(): array
    {
        return array_values(array_filter(
            parent::getAllOptions(),
            static fn (array $option): bool => $option['value'] !== ''
        ));
    }
}
