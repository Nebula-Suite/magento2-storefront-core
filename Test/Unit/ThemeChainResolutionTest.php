<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\App\State;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\NftCore\Model\ActiveTheme;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Theme\FallbackDirs;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;

/**
 * Child themes resolve like themes, not like strangers (T-06).
 *
 * The old resolution asked the ComponentRegistrar for `frontend/Nebula/Nft` by name, so a
 * child theme inherited every Magento behaviour (templates, layout, static files) and NONE of
 * this stack's own (manifest, skins, variants, compile input). What is pinned here is the chain:
 * ActiveTheme walks it once, FallbackDirs turns it into directories with the NFT theme as the
 * guaranteed floor, and the registries merge across it so a child adds and overrides without
 * touching the parent. The cache id carrying the chain fingerprint is asserted too, because that
 * is the piece a cleanup would delete first: without it, whichever store warms the cache hands
 * its discovery to every store on any other chain — cross-store, silent, cache-hit only.
 */
class ThemeChainResolutionTest extends TestCase
{
    private const NFT_DIR = '/design/frontend/Nebula/Nft';
    private const CHILD = 'frontend/MyVendor/nft-child';
    private const CHILD_DIR = '/design/frontend/MyVendor/nft-child';

    /** @var array<int, array{0: string, 1: string}> */
    private array $cacheSaves = [];

    protected function setUp(): void
    {
        $this->cacheSaves = [];
    }

    // ── ActiveTheme::chainPaths ─────────────────────────────────────────────────────────────

    public function testTheChainIsMostSpecificFirst(): void
    {
        $active = $this->activeTheme([ActiveTheme::NFT, self::CHILD]);

        self::assertSame([self::CHILD, ActiveTheme::NFT], $active->chainPaths());
    }

    public function testNoConfiguredThemeIsAnEmptyChain(): void
    {
        $design = $this->createStub(DesignInterface::class);
        $design->method('getConfigurationDesignTheme')->willReturn('');

        $active = new ActiveTheme(
            $design,
            $this->createStub(ThemeProviderInterface::class),
            $this->createStub(State::class),
        );

        self::assertSame([], $active->chainPaths());
    }

    /**
     * Unlike isNft(), the chain answers in admin and CLI: the JIT compile input is resolved on
     * admin renders, and the configured storefront theme is a scope-config read that does not
     * need a storefront request.
     */
    public function testTheChainResolvesOffTheFrontendToo(): void
    {
        $active = $this->activeTheme([ActiveTheme::NFT, self::CHILD], frontend: false);

        self::assertSame([self::CHILD, ActiveTheme::NFT], $active->chainPaths());
    }

    // ── FallbackDirs ────────────────────────────────────────────────────────────────────────

    public function testTheNftThemeIsTheFloorOfEveryChain(): void
    {
        self::assertSame(
            [self::CHILD_DIR, self::NFT_DIR],
            $this->fallbackDirs([self::CHILD, ActiveTheme::NFT])->dirs(),
            'chain dirs, most specific first',
        );
        self::assertSame(
            [self::NFT_DIR],
            $this->fallbackDirs([])->dirs(),
            'an empty chain still resolves the NFT theme',
        );
    }

    /** A chain entry with no directory on disk (a virtual admin-customised theme) contributes nothing. */
    public function testAnUnregisteredChainEntryIsSkipped(): void
    {
        $dirs = $this->fallbackDirs(['frontend/MyVendor/virtual', ActiveTheme::NFT]);

        self::assertSame([self::NFT_DIR], $dirs->dirs());
    }

    public function testFirstWithPrefersTheMostSpecificOwner(): void
    {
        $dirs = $this->fallbackDirs(
            [self::CHILD, ActiveTheme::NFT],
            files: [self::CHILD_DIR . '/web/dist/.vite/manifest.json', self::NFT_DIR . '/web/dist/.vite/manifest.json'],
        );

        self::assertSame(self::CHILD_DIR, $dirs->firstWith('web/dist/.vite/manifest.json'));
    }

    public function testFirstWithFallsBackToTheParent(): void
    {
        $dirs = $this->fallbackDirs(
            [self::CHILD, ActiveTheme::NFT],
            files: [self::NFT_DIR . '/web/dist/.vite/manifest.json'],
        );

        self::assertSame(self::NFT_DIR, $dirs->firstWith('web/dist/.vite/manifest.json'));
    }

    public function testTwoChainsHaveTwoFingerprints(): void
    {
        $child = $this->fallbackDirs([self::CHILD, ActiveTheme::NFT]);
        $bare = $this->fallbackDirs([]);

        self::assertNotSame($bare->fingerprint(), $child->fingerprint());
    }

    // ── Registries across the chain ─────────────────────────────────────────────────────────

    public function testAChildAddsAHeaderVariantWithoutTouchingTheParent(): void
    {
        $registry = $this->variantRegistry([
            self::NFT_DIR => ['header' => ['clean' => ['key' => 'clean', 'label' => 'Clean']]],
            self::CHILD_DIR => ['header' => ['branded' => ['key' => 'branded', 'label' => 'Branded']]],
        ]);

        self::assertSame(['branded', 'clean'], $registry->keys('header'));
    }

    public function testAChildOverridesASkinItRedeclaresAndInheritsTheRest(): void
    {
        $registry = $this->skinRegistry([
            self::NFT_DIR => [
                'default' => ['key' => 'default', 'label' => 'Default'],
                'midnight' => ['key' => 'midnight', 'label' => 'Midnight'],
            ],
            self::CHILD_DIR => [
                'default' => ['key' => 'default', 'label' => 'Rebranded default'],
            ],
        ]);

        self::assertSame(['default', 'midnight'], $registry->keys());
        self::assertSame('Rebranded default', ($registry->get('default') ?? [])['label'] ?? null);
    }

    public function testTheCacheIdCarriesTheChainFingerprint(): void
    {
        $this->skinRegistry([self::NFT_DIR => []])->all();

        self::assertCount(1, $this->cacheSaves);
        $fingerprint = $this->fallbackDirsUsed->fingerprint();
        self::assertStringContainsString($fingerprint, $this->cacheSaves[0][1]);
    }

    // ── Doubles ─────────────────────────────────────────────────────────────────────────────

    private FallbackDirs $fallbackDirsUsed;

    /**
     * @param string[] $chain theme full paths, root first, as getInheritedThemes() answers
     */
    private function activeTheme(array $chain, bool $frontend = true): ActiveTheme
    {
        $themes = [];
        foreach ($chain as $fullPath) {
            $theme = $this->createStub(ThemeInterface::class);
            $theme->method('getFullPath')->willReturn($fullPath);
            $themes[] = $theme;
        }
        $active = $themes[count($themes) - 1];
        $active->method('getInheritedThemes')->willReturn($themes);
        $active->method('getId')->willReturn(7);

        $design = $this->createStub(DesignInterface::class);
        $design->method('getConfigurationDesignTheme')->willReturn('7');

        $provider = $this->createStub(ThemeProviderInterface::class);
        $provider->method('getThemeById')->willReturn($active);

        $state = $this->createStub(State::class);
        $state->method('getAreaCode')->willReturn($frontend ? 'frontend' : 'adminhtml');

        return new ActiveTheme($design, $provider, $state);
    }

    /**
     * @param string[] $chainPaths most specific first, as ActiveTheme::chainPaths() answers
     * @param string[] $files paths that exist
     */
    private function fallbackDirs(array $chainPaths, array $files = []): FallbackDirs
    {
        $activeTheme = $this->createStub(ActiveTheme::class);
        $activeTheme->method('chainPaths')->willReturn($chainPaths);

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            static function (string $type, string $name): ?string {
                if ($type !== ComponentRegistrar::THEME) {
                    return null;
                }

                return match ($name) {
                    ActiveTheme::NFT => self::NFT_DIR,
                    self::CHILD => self::CHILD_DIR,
                    default => null,
                };
            },
        );

        $file = $this->createStub(File::class);
        $file->method('isExists')->willReturnCallback(
            static fn (string $path): bool => in_array($path, $files, true),
        );

        return new FallbackDirs($activeTheme, $registrar, $file);
    }

    /**
     * A File driver over an in-memory tree: dir => type/skin structure of decoded manifests.
     *
     * @param array<string, array<string, array<string, array<string, mixed>>>> $tree
     */
    private function variantRegistry(array $tree): VariantRegistry
    {
        [$file, $dirs] = $this->themeTree($tree, 'Magento_Theme/templates/variants', nested: true);

        return new VariantRegistry($dirs, $file, $this->serializer(), $this->cache(), $this->createStub(LoggerInterface::class), $this->createStub(ComponentRegistrarInterface::class));
    }

    /**
     * @param array<string, array<string, array<string, mixed>>> $tree dir => skin key => manifest
     */
    private function skinRegistry(array $tree): SkinRegistry
    {
        [$file, $dirs] = $this->themeTree($tree, 'Magento_Theme/templates/skins', nested: false);

        return new SkinRegistry($dirs, $file, $this->serializer(), $this->cache(), $this->createStub(LoggerInterface::class), $this->createStub(ComponentRegistrarInterface::class));
    }

    /**
     * @param array<string, mixed> $tree
     * @return array{0: File, 1: FallbackDirs}
     */
    private function themeTree(array $tree, string $subPath, bool $nested): array
    {
        $chain = array_keys($tree) === [self::NFT_DIR] ? [] : [self::CHILD, ActiveTheme::NFT];

        $roots = [];
        foreach ($tree as $dir => $content) {
            $roots[$dir . '/' . $subPath] = $content;
        }

        $file = $this->createStub(File::class);
        $file->method('isDirectory')->willReturnCallback(
            static function (string $path) use ($roots, $nested): bool {
                if (isset($roots[$path])) {
                    return true;
                }
                if (!$nested) {
                    return false;
                }

                return isset($roots[dirname($path)][basename($path)]);
            },
        );
        $file->method('readDirectory')->willReturnCallback(
            static function (string $path) use ($roots, $nested): array {
                if (isset($roots[$path])) {
                    $names = array_keys($roots[$path]);

                    return array_map(
                        static fn (string $n): string => $path . '/' . $n . ($nested ? '' : '.json'),
                        $names,
                    );
                }
                $typeContent = $roots[dirname($path)][basename($path)] ?? [];

                return array_map(
                    static fn (string $n): string => $path . '/' . $n . '.json',
                    array_keys($typeContent),
                );
            },
        );
        $file->method('fileGetContents')->willReturnCallback(
            static function (string $path) use ($roots, $nested): string {
                $name = basename($path, '.json');
                if ($nested) {
                    $type = basename(dirname($path));
                    $root = dirname($path, 2);
                    $manifest = $roots[$root][$type][$name] ?? [];
                } else {
                    $manifest = $roots[dirname($path)][$name] ?? [];
                }

                return (string) json_encode($manifest);
            },
        );

        // The chain used by FallbackDirs must answer directory checks too; reuse one stub for
        // both by rebuilding FallbackDirs over this file driver.
        $dirs = $this->fallbackDirsOver($chain, $file);
        $this->fallbackDirsUsed = $dirs;

        return [$file, $dirs];
    }

    /** @param string[] $chainPaths */
    private function fallbackDirsOver(array $chainPaths, File $file): FallbackDirs
    {
        $activeTheme = $this->createStub(ActiveTheme::class);
        $activeTheme->method('chainPaths')->willReturn($chainPaths);

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            static function (string $type, string $name): ?string {
                if ($type !== ComponentRegistrar::THEME) {
                    return null;
                }

                return match ($name) {
                    ActiveTheme::NFT => self::NFT_DIR,
                    self::CHILD => self::CHILD_DIR,
                    default => null,
                };
            },
        );

        return new FallbackDirs($activeTheme, $registrar, $file);
    }

    private function serializer(): SerializerInterface
    {
        $serializer = $this->createStub(SerializerInterface::class);
        $serializer->method('serialize')->willReturnCallback(
            static fn (mixed $value): string => (string) json_encode($value),
        );
        $serializer->method('unserialize')->willReturnCallback(
            static fn (string $value): mixed => json_decode($value, true),
        );

        return $serializer;
    }

    private function cache(): CollectionCache
    {
        $cache = $this->createStub(CollectionCache::class);
        $cache->method('load')->willReturn(false);
        $cache->method('save')->willReturnCallback(
            function (string $data, string $identifier): bool {
                $this->cacheSaves[] = [$data, $identifier];

                return true;
            },
        );

        return $cache;
    }
}
