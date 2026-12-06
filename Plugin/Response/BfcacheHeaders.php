<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Response;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Response\Http;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\ActiveTheme;

/**
 * Lets NFT pages the full page cache may store into the browser's back/forward cache.
 *
 * The built-in full page cache calls `setNoCacheHeaders()` on every page it stores, and core
 * answers with `no-store`, which bars the page from the back/forward cache. Magento's own fix
 * (magento/magento2#40750, packaged as GrimLink/magento-patch-bfcache) keeps `no-store` only for
 * pages without a public `s-maxage`. This applies the same rule until a release carries it.
 *
 * It only rewrites a header core just set with `no-store`, so on a Magento that already carries
 * the fix it finds nothing to change and stays out of the way. Uncacheable pages (cart,
 * checkout, account) never had a public `s-maxage` and keep `no-store`. Limited to NFT
 * storefronts because NFT's `bfcache.ts` refreshes the private state a restored page shows;
 * Luma and Hyvä do not.
 */
class BfcacheHeaders
{
    public const CONFIG_PATH = 'nebula_nft/performance/bfcache';

    private const ELIGIBLE = 'no-cache, must-revalidate, max-age=0';

    private bool $storable = false;

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ActiveTheme $activeTheme,
    ) {
    }

    /**
     * Note whether the page carried a public `s-maxage` before core overwrites it.
     *
     * @param Http $subject
     * @return null
     */
    public function beforeSetNoCacheHeaders(Http $subject)
    {
        $header = $subject->getHeader('Cache-Control');
        $this->storable = $header
            && preg_match('/public.*s-maxage=\d+/', (string) $header->getFieldValue()) === 1;

        return null;
    }

    /**
     * Drop `no-store` from a storable page on an NFT storefront that has the switch on.
     *
     * @param Http $subject
     * @param mixed $result
     * @return mixed
     */
    public function afterSetNoCacheHeaders(Http $subject, $result)
    {
        $storable = $this->storable;
        $this->storable = false;
        if (!$storable) {
            return $result;
        }

        $header = $subject->getHeader('Cache-Control');
        if (!$header || !str_contains((string) $header->getFieldValue(), 'no-store')) {
            return $result;
        }

        if (
            $this->scopeConfig->isSetFlag(self::CONFIG_PATH, ScopeInterface::SCOPE_STORE)
            && $this->activeTheme->isNft() === true
        ) {
            $subject->setHeader('cache-control', self::ELIGIBLE, true);
        }

        return $result;
    }
}
