<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Config\Backend;

use Magento\Framework\App\Cache\Type\Block as BlockCache;
use Magento\Framework\App\Config\Value;

/**
 * Config backend for the NFT appearance switchers (active skin, brand colours, component variants).
 *
 * These values are resolved at render time and baked into the Full-Page-Cached storefront shell
 * (the skin stylesheet <link> in root.phtml, the inline --token overrides in theme-head.phtml, the
 * chosen header/menu/footer/card variant markup). The parent Value::afterSave() only *invalidates*
 * the config cache — it never drops the rendered pages — so after an admin "Save Config" the
 * storefront keeps serving the previous look (up to the FPC TTL) until someone runs cache:flush.
 * That is the "switched the skin but it sticks" symptom: cache:clean only removes invalidated tags,
 * and nothing here invalidates the page cache.
 *
 * Cleaning the page + block caches on change makes the switch take effect on the next request with
 * no manual cache step. Only cleans when the value actually changed (afterSave) or an override row
 * is removed (afterDelete, i.e. reverting a website/store override back to inherit).
 */
class AppearanceCache extends Value
{
    /**
     * Cache types to purge when an appearance value changes. 'full_page' is used as a literal rather
     * than \Magento\PageCache\Model\Cache\Type::TYPE_IDENTIFIER so this backend carries no hard
     * dependency on Magento_PageCache; the framework Block type id is safe to reference directly.
     *
     * @var string[]
     */
    private const RENDERED_CACHE_TYPES = ['full_page', BlockCache::TYPE_IDENTIFIER];

    /**
     * @return $this
     */
    public function afterSave()
    {
        if ($this->isValueChanged()) {
            $this->cleanRenderedCaches();
        }

        return parent::afterSave();
    }

    /**
     * @return $this
     */
    public function afterDelete()
    {
        $this->cleanRenderedCaches();

        return parent::afterDelete();
    }

    private function cleanRenderedCaches(): void
    {
        foreach (self::RENDERED_CACHE_TYPES as $type) {
            $this->cacheTypeList->cleanType($type);
        }
    }
}
