<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\CatalogWidget;

use Magento\Framework\View\Element\AbstractBlock;
use Nebula\NftCore\Model\Card\CardLabels;
use Nebula\NftCore\ViewModel\CardFields;

/**
 * Core's ProductsList widget caches for 24h under a key that knows nothing of the card's labels and fields,
 * while the grid card renders them. Their keys join it so a label or field change repaints the widget.
 */
class CardCacheKey
{
    public function __construct(
        private readonly CardFields $cardFields,
        private readonly CardLabels $cardLabels
    ) {
    }

    /**
     * @param AbstractBlock $subject
     * @param array<int|string, mixed> $result
     * @return array<int|string, mixed>
     */
    public function afterGetCacheKeyInfo(AbstractBlock $subject, array $result): array
    {
        return array_merge($result, [$this->cardFields->cacheKey() . '|' . $this->cardLabels->cacheKey()]);
    }
}
