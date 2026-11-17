<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Category\Attribute\Source;

/**
 * Options for a category's product page band: follow the parent category or shop setting (the
 * default), no band, or one of the shop's CMS blocks by identifier.
 */
class PdpBandBlock extends GridPromoBlock
{
    protected const NONE_LABEL = 'No band';
}
