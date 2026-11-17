<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Category\Attribute\Source;

/**
 * Options for a category's bottom block: follow the parent category or shop setting (the
 * default), no block, or one of the shop's CMS blocks by identifier.
 */
class BottomBlock extends GridPromoBlock
{
    protected const NONE_LABEL = 'No bottom block';
}
