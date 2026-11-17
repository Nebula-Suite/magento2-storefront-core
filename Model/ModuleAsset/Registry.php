<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\ModuleAsset;

use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * Runtime registry of module assets: every enabled module that ships a file at a known
 * `view/frontend/web/` path contributes it to the storefront.
 *
 * Two are configured, in `etc/di.xml`, and together they are the extensibility contract
 * for a module that wants to look and behave like part of the storefront:
 *
 *   `view/frontend/web/css/module.css` → a `<link>` in the head
 *   `view/frontend/web/js/module.js`   → a `<script type="module">` at the end of the body
 *
 * Both are plain assets: token-consuming CSS, and a prebuilt ES module. Neither needs a theme
 * edit, layout XML, or a build step on the store.
 *
 * **Why runtime tags and not the theme's build.** A production Magento has no Node, which is
 * why `web/dist/` is committed. Anything routed through the Vite build — the Tailwind
 * `@source` scan, the `generated/module-css.css` manifest this replaced, or the hardcoded
 * `input` map a new JS entry would have to join — reaches a browser only if somebody installs
 * Node, rebuilds the theme package and commits the result into `vendor/`, where
 * `composer update` will overwrite it. That is not a contract a third party can rely on. A
 * `web/` asset is deployed by Magento's own static pipeline, so this route works wherever
 * Magento works and survives an update.
 *
 * **Why not layout XML.** `<head><css src="…"/>` or `<script src="…"/>` in a module's own
 * `default.xml` is stripped by the layout strip, which removes `//css` and `//script`
 * from every module layout file. Making that work means an `excludedFiles` entry in
 * nft-core's di.xml, i.e. an edit to the theme stack for every module that wants an asset.
 *
 * **Enabled, not merely installed** — the opposite of the policy in
 * {@see \Nebula\NftCore\Model\Tailwind\SourceGenerator}, and for the reason that makes
 * that one right: there, disabling a module would silently drop its classes from a compiled
 * bundle nobody rebuilds. Here the set is computed live, so a module that comes back brings
 * its assets with it on the next request. A disabled module renders no templates, and shipping
 * its CSS or registering its components anyway is dead weight at best.
 *
 * The discovered set is cached in Magento's **`collections`** type, for the same reason
 * {@see \Nebula\NftCore\Model\Skin\Registry} gives: a cache type of our own is absent
 * from `env.php` on an existing install, reports status 0 and is not added by
 * `setup:upgrade`, so every request would fall back to a filesystem walk until somebody ran
 * `cache:enable`. Installing or enabling a module already flushes the cache.
 */
class Registry
{
    /** @var string[]|null asset ids, sorted by module name */
    private ?array $assetIds = null;

    /**
     * @param string $modulePath file a module ships, relative to its own root
     * @param string $assetIdFormat sprintf template for the asset id, given the module name
     * @param string $cacheId cache key for this registry's discovered set
     */
    public function __construct(
        private readonly ComponentRegistrarInterface $componentRegistrar,
        private readonly ModuleListInterface $moduleList,
        private readonly File $file,
        private readonly SerializerInterface $serializer,
        private readonly CollectionCache $cache,
        private readonly string $modulePath = 'view/frontend/web/css/module.css',
        private readonly string $assetIdFormat = '%s::css/module.css',
        private readonly string $cacheId = 'nebula_nft_module_css_registry'
    ) {
    }

    /**
     * Asset ids of every contributed file, e.g. `Nebula_NftPro::css/module.css`, ordered by
     * module name so the cascade — and the order components register in — is the same on every
     * request and every install.
     *
     * The id goes through the normal view-file fallback, so a theme may override a module's asset
     * by shipping its own copy at the same id.
     *
     * @return string[]
     */
    public function assetIds(): array
    {
        if ($this->assetIds !== null) {
            return $this->assetIds;
        }

        $cached = $this->cache->load($this->cacheId);
        if (is_string($cached) && $cached !== '') {
            $decoded = $this->serializer->unserialize($cached);
            if (is_array($decoded)) {
                return $this->assetIds = array_values(array_filter($decoded, 'is_string'));
            }
        }

        $this->assetIds = $this->discover();
        $this->cache->save($this->serializer->serialize($this->assetIds), $this->cacheId);

        return $this->assetIds;
    }

    /**
     * Walk the registered modules and keep the enabled ones that ship the file.
     *
     * @return string[]
     */
    private function discover(): array
    {
        $ids = [];

        foreach ($this->componentRegistrar->getPaths(ComponentRegistrar::MODULE) as $module => $path) {
            $module = (string) $module;

            if (!$this->moduleList->has($module)) {
                continue;
            }

            if ($this->file->isFile($path . '/' . $this->modulePath)) {
                $ids[] = sprintf($this->assetIdFormat, $module);
            }
        }

        sort($ids, SORT_STRING);

        return $ids;
    }
}
