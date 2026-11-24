<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Skin;

use Fylgja\FontsProvider\Metrics\FallbackBuilder;
use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Serialize\SerializerInterface;
use Psr\Log\LoggerInterface;
use Nebula\NftCore\Model\Theme\FallbackDirs;

/**
 * Runtime registry of theme "skins", discovered from co-located JSON manifests
 * in the NFT theme at Magento_Theme/templates/skins/<key>.json, plus any a module
 * registers through the `skins` DI argument. A skin is a set of
 * design-token overrides, per-component variant selections and feature flags on top
 * of the theme's one stylesheet, so a merchant can restyle the storefront
 * store-scoped with no asset rebuild. A skin never ships CSS of its own.
 *
 * This mirrors Model\Variant\Registry but for a single flat type (there is one
 * kind of skin, not four kinds of component), so there are no per-type subdirs
 * and no per-type virtualTypes.
 *
 * The discovered set is cached in Magento's **`collections`** type, so
 * `bin/magento cache:clean collections` picks a new manifest up without a full flush.
 *
 * Not a cache type of our own, and the reason is worth keeping: a newly declared type is **absent
 * from `env.php` on an existing install and reports status 0**, and `setup:upgrade` does not add
 * it. Shipping one would have meant both registries silently falling back to a directory walk plus
 * a JSON decode per file on every request after an upgrade, until somebody ran `cache:enable`.
 * `collections` is a core type, enabled everywhere, already listed in Cache Management, and its
 * meaning — a set of files discovered and held — is exactly this.
 *
 * The ACTIVE skin selection is read live from store config by the ThemeConfig view model, so
 * switching skins in admin takes effect immediately. Only adding or removing a manifest file needs
 * the clean above.
 *
 * A module adds a skin with no theme edit by naming its manifest in its own di.xml:
 *
 *   <type name="Nebula\NftCore\Model\Skin\Registry">
 *       <arguments><argument name="skins" xsi:type="array">
 *           <item name="studio" xsi:type="string">Vendor_NftSkinStudio::skins/studio.json</item>
 *       </argument></arguments>
 *   </type>
 *
 * `Module_Name::path` resolves to `<module>/view/frontend/path`. The manifest's own `key` is
 * the skin key, as for theme skins. Module skins are read first and theme skins overwrite them
 * per key, so a theme stays the most specific word on a skin it re-declares. Uninstalling the
 * module drops its entry, and a stored key that no longer resolves falls back to no skin.
 *
 * A bad manifest is logged and skipped so it never breaks the storefront.
 *
 * @see \Nebula\NftCore\Model\Variant\Registry the component-variant sibling
 */
class Registry
{
    /** Path under the theme holding the skin manifests. */
    private const SKINS_PATH = 'Magento_Theme/templates/skins';

    private const CACHE_ID = 'nebula_nft_skin_registry';

    /** A skin of its own, and what a manifest without `kind` counts as. */
    public const KIND_BASE = 'base';

    /** A skin for a season or campaign, built on the base skin its manifest names in `base`. */
    public const KIND_SEASONAL = 'seasonal';

    /** The font roles a skin may declare, each feeding the `--font-<role>` token. */
    public const FONT_ROLES = ['body', 'heading', 'accent'];

    /** A family name as it may appear unquoted in a font stack, since the token sanitiser strips quotes. */
    private const FAMILY_PATTERN = '/^[A-Za-z][A-Za-z0-9 -]*$/';

    /** A `Module_Name::path` asset id of a woff2 file, the only format worth preloading. */
    private const PRELOAD_PATTERN = '/^[A-Za-z0-9]+_[A-Za-z0-9]+::[A-Za-z0-9_\/.-]+\.woff2$/';

    /** The only font provider the download command can fetch from. */
    public const FONT_PROVIDER = 'fontsource';

    private const FONT_WEIGHT_PATTERN = '/^[1-9]00$/';

    private const FONT_STYLES = ['normal', 'italic'];

    private const FONT_SUBSET_PATTERN = '/^[a-z][a-z0-9-]*$/';

    /** The one remote font host a skin may load from, and only when it names a stylesheet there. */
    public const REMOTE_STYLESHEET_ORIGIN = 'https://fonts.googleapis.com';

    /** @var array<string,array<string,mixed>>|null key => manifest */
    private ?array $loaded = null;

    /**
     * @param array<string,string> $skins key => `Module_Name::path` of a module-shipped manifest
     */
    public function __construct(
        private readonly FallbackDirs $themeDirs,
        private readonly File $file,
        private readonly SerializerInterface $serializer,
        private readonly CollectionCache $cache,
        private readonly LoggerInterface $logger,
        private readonly ComponentRegistrarInterface $componentRegistrar,
        private readonly array $skins = []
    ) {
    }

    /**
     * All skins, ordered by `order` then `key`.
     *
     * @return array<int,array<string,mixed>>
     */
    public function all(): array
    {
        return array_values($this->load());
    }

    /**
     * Valid skin keys.
     *
     * @return string[]
     */
    public function keys(): array
    {
        return array_keys($this->load());
    }

    /**
     * A single skin manifest, or null if the key is unknown.
     *
     * @return array<string,mixed>|null
     */
    public function get(string $key): ?array
    {
        return $this->load()[$key] ?? null;
    }

    /**
     * The default skin key: the manifest flagged "default", else the first by
     * order, else an empty string when no skins exist.
     */
    public function default(): string
    {
        foreach ($this->load() as $key => $manifest) {
            if (!empty($manifest['default'])) {
                return (string) $key;
            }
        }

        return (string) (array_key_first($this->load()) ?? '');
    }

    /**
     * Discover + cache the manifests keyed by skin key. Cached as a serialized
     * map; rebuilt from the filesystem on a cache miss.
     *
     * @return array<string,array<string,mixed>>
     */
    private function load(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        // The chain fingerprint is part of the id, and dropping it would not be an optimisation:
        // two stores can resolve through different theme chains (one on NFT, one on a child), and
        // a chain-blind id lets whichever store warms the cache first hand its skins to the other
        // — cross-store, silent, and only on a cache hit (T-06).
        // The module pool joins the id for the same reason: DI is per area and per install state.
        $cacheId = self::CACHE_ID . '_' . $this->themeDirs->fingerprint()
            . '_' . substr(hash('sha256', implode('|', $this->skins)), 0, 12);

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
     * Read the module pool, then glob the skin manifests of every theme in the fallback chain, and
     * build the key => manifest map. Parent themes are read first and more specific themes overwrite per KEY, so a child
     * inherits every skin it does not mention, overrides the ones it re-declares, and adds its
     * own (T-06).
     *
     * @return array<string,array<string,mixed>>
     */
    private function discover(): array
    {
        $result = [];
        foreach ($this->skins as $id) {
            $path = $this->modulePath((string) $id);
            $manifest = $path === null ? null : $this->readManifest($path);
            if ($manifest !== null) {
                $result[$manifest['key']] = $manifest;
            }
        }

        foreach (array_reverse($this->themeDirs->dirs()) as $themePath) {
            $root = $themePath . '/' . self::SKINS_PATH;
            if (!$this->file->isDirectory($root)) {
                continue;
            }

            foreach ($this->file->readDirectory($root) as $entry) {
                if (substr($entry, -5) !== '.json') {
                    continue;
                }
                $manifest = $this->readManifest($entry);
                if ($manifest !== null) {
                    $result[$manifest['key']] = $manifest;
                }
            }
        }

        return $this->sort($result);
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
            $this->logger->warning('NFT skin manifest not found for pool entry: ' . $id);
            return null;
        }

        return $path;
    }

    /**
     * Parse and validate one manifest file. Returns null (and logs) on invalid
     * JSON or a missing key/label so a bad file never breaks the storefront.
     * Optional fields are normalised to a stable shape.
     *
     * @return array<string,mixed>|null
     */
    private function readManifest(string $path): ?array
    {
        try {
            $data = $this->serializer->unserialize($this->file->fileGetContents($path));
        } catch (\Throwable $e) {
            $this->logger->warning('NFT skin manifest is not valid JSON: ' . $path, ['exception' => $e]);
            return null;
        }

        if (!is_array($data) || !isset($data['key'], $data['label']) || !is_string($data['key'])) {
            $this->logger->warning('NFT skin manifest missing key/label: ' . $path);
            return null;
        }

        $data['order'] = (int) ($data['order'] ?? 0);
        $data['default'] = !empty($data['default']);
        $data['tokens'] = is_array($data['tokens'] ?? null) ? $data['tokens'] : [];
        $data['variants'] = is_array($data['variants'] ?? null) ? $data['variants'] : [];
        $data['flags'] = is_array($data['flags'] ?? null) ? $data['flags'] : [];
        $data['fonts'] = $this->fonts($data['fonts'] ?? null, $path);
        $data['kind'] = ($data['kind'] ?? null) === self::KIND_SEASONAL ? self::KIND_SEASONAL : self::KIND_BASE;
        $data['base'] = $data['kind'] === self::KIND_SEASONAL && is_string($data['base'] ?? null)
            ? trim($data['base'])
            : '';
        $data['months'] = $data['kind'] === self::KIND_SEASONAL ? $this->months($data['months'] ?? null, $path) : null;

        return $data;
    }

    /**
     * The months of the year a seasonal skin is meant for, `from` and `to` inclusive (1 to 12). A
     * range may wrap over the new year, so 11 to 2 is November to February. Null when the manifest
     * declares none or a malformed one, which is logged.
     *
     * @param mixed $months the raw `months` value from the manifest
     * @param string $path the manifest file, for the log
     * @return array{from: int, to: int}|null
     */
    private function months(mixed $months, string $path): ?array
    {
        if ($months === null) {
            return null;
        }
        $from = is_array($months) ? ($months['from'] ?? null) : null;
        $to = is_array($months) ? ($months['to'] ?? null) : null;
        if (!is_int($from) || !is_int($to) || $from < 1 || $from > 12 || $to < 1 || $to > 12) {
            $this->logger->warning('NFT skin months need a from and to month between 1 and 12: ' . $path);
            return null;
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * Whether a month (1 to 12) falls in a skin's month range, wrapping over the new year.
     *
     * @param array{from: int, to: int} $months
     * @param int $month
     * @return bool
     */
    public static function inMonths(array $months, int $month): bool
    {
        return $months['from'] <= $months['to']
            ? $month >= $months['from'] && $month <= $months['to']
            : $month >= $months['from'] || $month <= $months['to'];
    }

    /**
     * Normalise a manifest's `fonts` block. Each of the roles (body, heading, accent) takes a
     * `family`, optional `fallbacks` and optional `preload` asset ids of woff2 files; `stylesheet`
     * is the one remote source a skin may ask for. Anything malformed is dropped and logged, so a
     * typo costs the font, never the page.
     *
     * @param mixed $fonts the raw `fonts` value from the manifest
     * @param string $path the manifest file, for the log
     * @return array{roles: array<string, array{family: string, fallbacks: string[], preload: string[]}>, stylesheet: string}
     */
    private function fonts(mixed $fonts, string $path): array
    {
        $result = ['roles' => [], 'stylesheet' => ''];
        if (!is_array($fonts)) {
            return $result;
        }

        foreach (self::FONT_ROLES as $role) {
            $font = $fonts[$role] ?? null;
            if ($font === null) {
                continue;
            }
            $family = is_array($font) && is_string($font['family'] ?? null) ? trim($font['family']) : '';
            if (!preg_match(self::FAMILY_PATTERN, $family)) {
                $this->logger->warning(sprintf('NFT skin font "%s" has no usable family: %s', $role, $path));
                continue;
            }
            $result['roles'][$role] = [
                'family' => $family,
                'fallbacks' => $this->strings($font['fallbacks'] ?? [], self::FAMILY_PATTERN),
                'preload' => $this->strings($font['preload'] ?? [], self::PRELOAD_PATTERN),
            ];
            $download = $this->fontDownload($font, $role, $path);
            if ($download !== null) {
                $result['roles'][$role]['download'] = $download;
            }
        }

        $stylesheet = $fonts['stylesheet'] ?? '';
        if (is_string($stylesheet) && $stylesheet !== '') {
            if (str_starts_with($stylesheet, self::REMOTE_STYLESHEET_ORIGIN . '/')) {
                $result['stylesheet'] = $stylesheet;
            } else {
                $this->logger->warning('NFT skin font stylesheet is not on ' . self::REMOTE_STYLESHEET_ORIGIN . ': ' . $path);
            }
        }

        return $result;
    }

    /**
     * The download declaration of a font role: `provider` plus optional `weights`, `styles` and
     * `subsets`, defaulting to 400, normal and latin. `fallback` says a metric adjusted fallback
     * face is written for it: on unless `adjustFallback` is false or no declared fallback is a
     * font it can reshape. Null when the role names no provider or one the command cannot fetch from.
     *
     * @param array<string,mixed> $font the raw role
     * @param string $role body, heading or accent
     * @param string $path the manifest file, for the log
     * @return array{provider: string, weights: int[], styles: string[], subsets: string[], fallback: bool}|null
     */
    private function fontDownload(array $font, string $role, string $path): ?array
    {
        if (!isset($font['provider'])) {
            return null;
        }
        if ($font['provider'] !== self::FONT_PROVIDER) {
            $this->logger->warning(sprintf('NFT skin font "%s" names an unknown provider: %s', $role, $path));
            return null;
        }

        $weights = array_map('intval', $this->strings(
            array_map('strval', is_array($font['weights'] ?? null) ? $font['weights'] : []),
            self::FONT_WEIGHT_PATTERN
        ));

        return [
            'provider' => self::FONT_PROVIDER,
            'weights' => $weights ?: [400],
            'styles' => array_values(array_intersect(
                self::FONT_STYLES,
                is_array($font['styles'] ?? null) ? $font['styles'] : []
            )) ?: ['normal'],
            'subsets' => $this->strings($font['subsets'] ?? [], self::FONT_SUBSET_PATTERN) ?: ['latin'],
            'fallback' => ($font['adjustFallback'] ?? true) !== false
                && FallbackBuilder::pickFallback($this->strings($font['fallbacks'] ?? [], self::FAMILY_PATTERN)) !== null,
        ];
    }

    /**
     * The module that ships a skin through the pool, or null for a theme skin or an unknown key.
     * Read from the pool entries directly, since the cached manifests do not record their origin.
     *
     * @param string $key the skin key
     * @return string|null Vendor_Module
     */
    public function moduleOf(string $key): ?string
    {
        foreach ($this->skins as $id) {
            $path = $this->modulePath((string) $id);
            $manifest = $path === null ? null : $this->readManifest($path);
            if ($manifest !== null && $manifest['key'] === $key) {
                return explode('::', (string) $id, 2)[0];
            }
        }

        return null;
    }

    /**
     * The strings of a list that match a pattern, in order and without duplicates.
     *
     * @param mixed $values the raw list
     * @param string $pattern the regex every kept value matches
     * @return string[]
     */
    private function strings(mixed $values, string $pattern): array
    {
        if (!is_array($values)) {
            return [];
        }

        $kept = array_filter(
            array_map(static fn (mixed $value): string => is_string($value) ? trim($value) : '', $values),
            static fn (string $value): bool => (bool) preg_match($pattern, $value)
        );

        return array_values(array_unique($kept));
    }

    /**
     * Order skins by `order` then `key`.
     *
     * @param array<string,array<string,mixed>> $skins
     * @return array<string,array<string,mixed>>
     */
    private function sort(array $skins): array
    {
        uasort($skins, static function (array $a, array $b): int {
            return [$a['order'], $a['key']] <=> [$b['order'], $b['key']];
        });

        return $skins;
    }
}
