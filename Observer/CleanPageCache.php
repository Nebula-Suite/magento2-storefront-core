<?php

declare(strict_types=1);

namespace Nebula\NftCore\Observer;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\PageCache\Cache as PageCache;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/**
 * Saving any field of the nebula_nft section drops the stored storefront pages, so the change shows
 * on the next request. The section has fields without a backend model, and the parent config value
 * only invalidates the config cache.
 *
 * The whole pool is cleaned instead of a tag: on Magento 2.4.9 stored pages can lack a tag link, and
 * a tag clean then leaves them serving the old look until they expire.
 */
class CleanPageCache implements ObserverInterface
{
    private const BLOCK_CACHE_TYPE = 'block_html';

    public function __construct(
        private readonly PageCache $pageCache,
        private readonly TypeListInterface $cacheTypeList
    ) {
    }

    /**
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        $this->pageCache->clean();
        $this->cacheTypeList->cleanType(self::BLOCK_CACHE_TYPE);
    }
}
