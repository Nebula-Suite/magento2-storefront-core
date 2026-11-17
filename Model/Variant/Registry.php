<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Variant;

use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Serialize\SerializerInterface;
use Psr\Log\LoggerInterface;
use Nebula\NftCore\Model\Theme\FallbackDirs;

/**
 * Runtime registry of component variants (header/menu/footer/...), discovered
 * from co-located JSON manifests in the NFT theme, plus any a module registers
 * through the `variants` DI argument. A manifest lives next to its variant template at
 * theme: Magento_Theme/templates/variants/<type>/<key>.json and is the single
 * source of truth for which variants exist and their metadata. See
 * docs/proposals/06-ui-variant-switching.md.
 *
 * The registry reads every theme in the active fallback chain, parent first, so a child theme
 * inherits the variants it does not mention, overrides the ones it re-declares (same type and
 * key), and adds its own without touching the parent (T-06). A child variant's template resolves
 * through Magento's own theme fallback, so a manifest added in the child points at a template
 * shipped in the child.
 *
 * The discovered set is cached in Magento's **`collections`** type, so the per-request view-model
 * lookups do not hit the filesystem, and `bin/magento cache:clean collections` picks a new manifest
 * up without a full flush. Why that type rather than one of ours is explained on
 * Model\Skin\Registry, and it is not a detail: a newly declared cache type arrives **disabled** on
 * an existing install.
 *
 * A module ships a variant the same way a module ships a skin:
 *
 *   <type name="Nebula\NftCore\Model\Variant\Registry">
 *       <arguments><argument name="variants" xsi:type="array">
 *           <item name="header_centered" xsi:type="string">Vendor_Module::templates/variants/header/centered.json</item>
 *       </argument></arguments>
 *   </type>
 *
 * `Module_Name::path` resolves to `<module>/view/frontend/path`, the manifest's parent directory
 * is its type, as in the theme, and its template defaults to `Module_Name::variants/<type>/<key>.phtml`.
 * Module variants are read first and theme variants overwrite them per type and key.
 */
class Registry
{
    /** Path under the theme holding the per-type variant manifests + templates. */
    private const VARIANTS_PATH = 'Magento_Theme/templates/variants';

    private const CACHE_ID = 'nebula_nft_variant_registry';

    /** @var array<string,array<string,array<string,mixed>>>|null type => key => manifest */
    private ?array $loaded = null;

    /**
     * @param array<string,string> $variants name => `Module_Name::path` of a module-shipped manifest
     */
    public function __construct(
        private readonly FallbackDirs $themeDirs,
        private readonly File $file,
        private readonly SerializerInterface $serializer,
        private readonly CollectionCache $cache,
        private readonly LoggerInterface $logger,
        private readonly ComponentRegistrarInterface $componentRegistrar,
        private readonly array $variants = []
    ) {
    }

    /**
     * All variants for a type, ordered by `order` then `key`.
     *
     * @return array<int,array<string,mixed>>
     */
    public function all(string $type): array
    {
        return array_values($this->load()[$type] ?? []);
    }

    /**
     * Valid variant keys for a type.
     *
     * @return string[]
     */
    public function keys(string $type): array
    {
        return array_keys($this->load()[$type] ?? []);
    }

    /**
     * A single variant manifest, or null if the key is unknown.
     *
     * @return array<string,mixed>|null
     */
    public function get(string $type, string $key): ?array
    {
        return $this->load()[$type][$key] ?? null;
    }

    /**
     * The default variant key for a type: the manifest flagged "default", else
     * the first by order, else an empty string when the type has no variants.
     */
    public function default(string $type): string
    {
        foreach ($this->load()[$type] ?? [] as $key => $manifest) {
            if (!empty($manifest['default'])) {
                return (string) $key;
            }
        }

        return (string) (array_key_first($this->load()[$type] ?? []) ?? '');
    }

    /**
     * Discover + cache the manifests grouped by type. Cached as a serialized
     * map; rebuilt from the filesystem on a cache miss.
     *
     * @return array<string,array<string,array<string,mixed>>>
     */
    private function load(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        // Chain fingerprint in the id, for the same reason as the skin registry: stores on
        // different theme chains must not read each other's discovery back. See
        // Skin\Registry::load() for the full reasoning.
        $cacheId = self::CACHE_ID . '_' . $this->themeDirs->fingerprint()
            . '_' . substr(hash('sha256', implode('|', $this->variants)), 0, 12);

        $cached = $this->cache->load($cacheId);
        if (is_string($cached) && $cached !== '') {
            $decoded = $this->serializer->unserialize($cached);
            if (is_array($decoded)) {
                return $this->loaded = $decoded;
            }
        }

        $this->loaded = $this->discover();
        $this->cache->save(
            $this->serializer->serialize($this->loaded),
            $cacheId
        );

        return $this->loaded;
    }

    /**
     * Read the module pool, then glob the theme's variant manifests, and build the
     * type => key => manifest map. The directory name is the authoritative type;
     * missing template/type fields are filled by convention.
     *
     * @return array<string,array<string,array<string,mixed>>>
     */
    private function discover(): array
    {
        $result = [];
        foreach ($this->variants as $id) {
            $id = (string) $id;
            $path = $this->modulePath($id);
            $type = $path === null ? '' : basename(dirname($path));
            $manifest = $path === null ? null : $this->readManifest($path, $type, strstr($id, '::', true));
            if ($manifest !== null) {
                $result[$type][$manifest['key']] = $manifest;
            }
        }

        foreach (array_reverse($this->themeDirs->dirs()) as $themePath) {
            $root = $themePath . '/' . self::VARIANTS_PATH;
            if (!$this->file->isDirectory($root)) {
                continue;
            }

            foreach ($this->file->readDirectory($root) as $typeDir) {
                if (!$this->file->isDirectory($typeDir)) {
                    continue;
                }
                $type = basename($typeDir);

                foreach ($this->file->readDirectory($typeDir) as $entry) {
                    if (substr($entry, -5) !== '.json') {
                        continue;
                    }
                    $manifest = $this->readManifest($entry, $type);
                    if ($manifest !== null) {
                        $result[$type][$manifest['key']] = $manifest;
                    }
                }
            }
        }

        // Sorted after the whole chain is merged, not per theme: a child's added variant has to
        // take its place in the parent's ordering, not trail it.
        foreach ($result as $type => $variants) {
            $result[$type] = $this->sort($variants);
        }

        return $result;
    }

    /**
     * Resolve a `Module_Name::path` pool entry to `<module>/view/frontend/path`. Null (logged)
     * for a malformed id, an unregistered module or a missing file.
     */
    private function modulePath(string $id): ?string
    {
        $parts = explode('::', $id, 2);
        $moduleDir = count($parts) === 2
            ? $this->componentRegistrar->getPath(ComponentRegistrar::MODULE, $parts[0])
            : null;
        $path = $moduleDir === null ? null : $moduleDir . '/view/frontend/' . ltrim($parts[1], '/');

        if ($path === null || !$this->file->isFile($path)) {
            $this->logger->warning('NFT variant manifest not found for pool entry: ' . $id);
            return null;
        }

        return $path;
    }

    /**
     * Parse and validate one manifest file. Returns null (and logs) on invalid
     * JSON or a missing key/label so a bad file never breaks the storefront.
     *
     * @param string $path Manifest file
     * @param string $type Variant type, the manifest's directory name
     * @param string $module Template scope for the default template: the theme's Magento_Theme or the shipping module
     * @return array<string,mixed>|null
     */
    private function readManifest(string $path, string $type, string $module = 'Magento_Theme'): ?array
    {
        try {
            $data = $this->serializer->unserialize($this->file->fileGetContents($path));
        } catch (\Throwable $e) {
            $this->logger->warning('NFT variant manifest is not valid JSON: ' . $path, ['exception' => $e]);
            return null;
        }

        if (!is_array($data) || !isset($data['key'], $data['label']) || !is_string($data['key'])) {
            $this->logger->warning('NFT variant manifest missing key/label: ' . $path);
            return null;
        }

        $data['type'] = $type;
        $data['template'] ??= $module . '::variants/' . $type . '/' . $data['key'] . '.phtml';
        $data['order'] = (int) ($data['order'] ?? 0);
        $data['default'] = !empty($data['default']);

        return $data;
    }

    /**
     * Order a type's variants by `order` then `key`.
     *
     * @param array<string,array<string,mixed>> $variants
     * @return array<string,array<string,mixed>>
     */
    private function sort(array $variants): array
    {
        uasort($variants, static function (array $a, array $b): int {
            return [$a['order'], $a['key']] <=> [$b['order'], $b['key']];
        });

        return $variants;
    }
}
