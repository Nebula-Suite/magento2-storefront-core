<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\CatalogWidget;

use Magento\Framework\View\Element\AbstractBlock;
use Nebula\NftCore\Model\Product\NotSalableReasons;

/**
 * Core's ProductsList widget caches for 24h under a key that knows nothing of the not salable providers,
 * while the grid card renders their reason. Their key joins it so a provider change repaints the widget.
 */
class NotSalableCacheKey
{
    public function __construct(private readonly NotSalableReasons $notSalableReasons)
    {
    }

    /**
     * @param AbstractBlock $subject
     * @param array<int|string, mixed> $result
     * @return array<int|string, mixed>
     */
    public function afterGetCacheKeyInfo(AbstractBlock $subject, array $result): array
    {
        $key = $this->notSalableReasons->cacheKey();

        return $key === '' ? $result : array_merge($result, [$key]);
    }
}
