<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Serialize\SerializerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Nebula\NftCore\Model\ActiveTheme;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Theme\FallbackDirs;
use Nebula\NftCore\ViewModel\Assets\ViteManifest;

/**
 * The two lookups every NFT page makes before it can render anything: which files the build
 * produced, and which skin the store is wearing.
 *
 * Both fail the same way — silently, and to a page that still returns 200. A manifest that cannot be
 * read gives every asset lookup a null, and the storefront renders unstyled with no script; a skin
 * manifest that cannot be parsed drops that skin from the picker, and a merchant sees their theme
 * missing from a dropdown with nothing to say why. So the contract for both is: degrade to empty,
 * log, and never throw — a not-yet-built theme must not fatal a page.
 *
 * The manifest side is content-hashed on purpose, which is what replaced the `static/version<N>`
 * workaround: a rebuilt bundle is a new filename, so nothing has to remember to bust a cache. That
 * makes the `dist/` prefix load-bearing rather than cosmetic — the path is handed to
 * `getViewFileUrl()`, and a wrong prefix is a 404 for every asset on the site.
 *
 * The skin registry is a discover → validate → normalise → sort → cache pipeline, and each stage has
 * its own failure. Normalisation is the quiet one: every optional field gets a stable shape, so the
 * consumers can read `$skin['tokens']` without asking whether the merchant who wrote the JSON
 * remembered it.
 */
class StorefrontResolutionTest extends TestCase
{
    private const THEME = 'frontend/Nebula/Nft';
    private const THEME_PATH = '/var/www/app/design/frontend/Nebula/Nft';
    private const MANIFEST = self::THEME_PATH . '/web/dist/.vite/manifest.json';
    private const SKINS = self::THEME_PATH . '/Magento_Theme/templates/skins';

    /** @var list<string> */
    private array $warnings = [];

    // ── the built assets ───────────────────────────────────────────────────────────────────────

    /**
     * The whole point of the manifest: a logical entry name in a template becomes the hashed file
     * the build actually wrote.
     */
    public function testAnEntryResolvesToTheHashedFileTheBuildWrote(): void
    {
        $vite = $this->vite(['ts/core.ts' => ['file' => 'nft-core.a1b2c3d4.js']]);

        $this->assertSame('dist/nft-core.a1b2c3d4.js', $vite->assetPath('ts/core.ts'));
    }

    /**
     * The `dist/` prefix is the Vite outDir relative to the theme's `web/`, and the result goes
     * straight to `getViewFileUrl()`. Getting it wrong is a 404 for every asset on the site, which
     * is why it is asserted rather than assumed.
     */
    public function testTheResolvedPathIsRelativeToTheThemesWebRoot(): void
    {
        $vite = $this->vite(['ts/core.ts' => ['file' => 'nested/deep/nft.js']]);

        $this->assertSame('dist/nested/deep/nft.js', $vite->assetPath('ts/core.ts'));
    }

    public function testTheStylesheetsAnEntryPullsInAreResolvedToo(): void
    {
        $vite = $this->vite(['ts/core.ts' => ['file' => 'nft.js', 'css' => ['nft.9f8e.css', 'vendor.1a2b.css']]]);

        $this->assertSame(['dist/nft.9f8e.css', 'dist/vendor.1a2b.css'], $vite->cssPaths('ts/core.ts'));
    }

    /**
     * An unknown entry is null, not a guess. A template asking for something the build did not
     * produce must render no tag at all rather than a `<script src>` pointing at a file that is not
     * there — one is a missing feature, the other is a console error on every page.
     */
    /**
     * @param array<string, array<string, mixed>> $manifest
     */
    #[DataProvider('unknownEntryProvider')]
    public function testAnEntryTheBuildDidNotProduceResolvesToNothing(array $manifest, string $entry): void
    {
        $vite = $this->vite($manifest);

        $this->assertNull($vite->assetPath($entry));
        $this->assertSame([], $vite->cssPaths($entry));
    }

    /**
     * @return array<string, array{0: array<string, array<string, mixed>>, 1: string}>
     */
    public static function unknownEntryProvider(): array
    {
        return [
            'an entry that is not in the manifest' => [['ts/core.ts' => ['file' => 'a.js']], 'ts/gone.ts'],
            'a record whose file is not a string' => [['ts/core.ts' => ['file' => ['a.js']]], 'ts/core.ts'],
            'an empty manifest' => [[], 'ts/core.ts'],
        ];
    }

    /**
     * An entry can contribute stylesheets without a script — a CSS-only entry is an ordinary Vite
     * output — so a missing `file` costs the script tag and nothing else.
     */
    public function testAnEntryWithStylesheetsButNoScriptStillResolvesItsStylesheets(): void
    {
        $vite = $this->vite(['css/print.css' => ['css' => ['print.7d6c.css']]]);

        $this->assertNull($vite->assetPath('css/print.css'));
        $this->assertSame(['dist/print.7d6c.css'], $vite->cssPaths('css/print.css'));
    }

    /** A record whose `css` is not a list is no stylesheets rather than a walk over a string. */
    public function testARecordWithAMalformedCssListYieldsNoStylesheets(): void
    {
        $vite = $this->vite(['ts/core.ts' => ['file' => 'a.js', 'css' => 'nft.css']]);

        $this->assertSame([], $vite->cssPaths('ts/core.ts'));
    }

    /**
     * A theme that has never been built. This is the state of every fresh checkout, so it has to be
     * a warning and an empty map rather than an exception — the page renders unstyled and the
     * developer is told to run the build.
     */
    #[DataProvider('unreadableManifestProvider')]
    public function testAThemeThatWasNeverBuiltWarnsRatherThanFatals(
        ?string $themePath,
        bool $exists,
        mixed $contents
    ): void {
        $vite = $this->vite(null, themePath: $themePath, manifestExists: $exists, rawManifest: $contents);

        $this->assertNull($vite->assetPath('ts/core.ts'));
        $this->assertCount(1, $this->warnings);
    }

    /**
     * @return array<string, array{0: string|null, 1: bool, 2: mixed}>
     */
    public static function unreadableManifestProvider(): array
    {
        return [
            'the theme is not registered' => [null, false, ''],
            'the manifest has not been written' => [self::THEME_PATH, false, ''],
            'the manifest is not valid JSON' => [self::THEME_PATH, true, 'not json {'],
        ];
    }

    /** A manifest that parses to something that is not a map is empty rather than iterated. */
    public function testAManifestThatIsNotAMapIsTreatedAsEmpty(): void
    {
        $vite = $this->vite(null, manifestExists: true, rawManifest: '"a string"');

        $this->assertNull($vite->assetPath('ts/core.ts'));
    }

    /**
     * Read once per request. Every template on the page asks this view model for something, and
     * re-reading a file per lookup would be a disk hit per asset.
     */
    public function testTheManifestIsReadOncePerRequest(): void
    {
        $vite = $this->vite(['ts/core.ts' => ['file' => 'a.js'], 'ts/other.ts' => ['file' => 'b.js']]);

        $vite->assetPath('ts/core.ts');
        $vite->assetPath('ts/other.ts');
        $vite->cssPaths('ts/core.ts');

        $this->assertSame(1, $this->manifestReads);
    }

    /** And a missing one is not re-checked either, so a broken build costs one warning, not fifty. */
    public function testAMissingManifestIsWarnedAboutOnce(): void
    {
        $vite = $this->vite(null, manifestExists: false);

        $vite->assetPath('ts/core.ts');
        $vite->assetPath('ts/other.ts');

        $this->assertCount(1, $this->warnings);
    }

    // ── the skin registry ──────────────────────────────────────────────────────────────────────

    public function testSkinsAreDiscoveredFromTheirManifests(): void
    {
        $registry = $this->skins([
            'base.json' => ['key' => 'base', 'label' => 'Base'],
            'shopify.json' => ['key' => 'shopify', 'label' => 'Shopify'],
        ]);

        $this->assertSame(['base', 'shopify'], $registry->keys());
        $this->assertSame('Base', $registry->get('base')['label']);
    }

    /** Only JSON files. A README or an editor's swap file beside them is not a skin. */
    public function testOnlyJsonFilesAreReadAsSkins(): void
    {
        $registry = $this->skins([
            'base.json' => ['key' => 'base', 'label' => 'Base'],
            'README.md' => 'not json',
            '.base.json.swp' => 'binary rubbish',
            'base.json.bak' => ['key' => 'stale', 'label' => 'Stale'],
        ]);

        $this->assertSame(['base'], $registry->keys());
    }

    /**
     * Ordered by `order` then key, so two skins that forgot to set one are still in a stable order
     * rather than whatever the filesystem returned — a picker that reshuffles between deploys reads
     * as a bug in the picker.
     */
    public function testSkinsAreOrderedByTheirOrderThenTheirKey(): void
    {
        $registry = $this->skins([
            'c.json' => ['key' => 'c', 'label' => 'C', 'order' => 20],
            'b.json' => ['key' => 'b', 'label' => 'B'],
            'a.json' => ['key' => 'a', 'label' => 'A'],
            'd.json' => ['key' => 'd', 'label' => 'D', 'order' => 10],
        ]);

        $this->assertSame(['a', 'b', 'd', 'c'], $registry->keys());
    }

    /**
     * The default is the one that says so. Without a flagged manifest it is the first by order,
     * which is why the ordering above is not cosmetic — it decides what an unconfigured store wears.
     */
    /**
     * @param array<string, array<string, mixed>> $manifests
     */
    #[DataProvider('defaultSkinProvider')]
    public function testTheDefaultSkinIsTheFlaggedOneOrTheFirst(array $manifests, string $expected): void
    {
        $this->assertSame($expected, $this->skins($manifests)->default());
    }

    /**
     * @return array<string, array{0: array<string, array<string, mixed>>, 1: string}>
     */
    public static function defaultSkinProvider(): array
    {
        return [
            'one is flagged' => [
                [
                    'a.json' => ['key' => 'a', 'label' => 'A'],
                    'z.json' => ['key' => 'z', 'label' => 'Z', 'default' => true],
                ],
                'z',
            ],
            'none is, so the first by order wins' => [
                [
                    'b.json' => ['key' => 'b', 'label' => 'B', 'order' => 20],
                    'a.json' => ['key' => 'a', 'label' => 'A', 'order' => 10],
                ],
                'a',
            ],
            'no skins at all' => [[], ''],
        ];
    }

    /**
     * Every optional field is normalised, so a consumer can read `$skin['tokens']` without asking
     * whether the person who wrote the JSON remembered it. This is the quiet half of the registry:
     * without it every template needs its own `?? []`.
     */
    public function testAMinimalManifestIsFilledOutToAStableShape(): void
    {
        $skin = $this->skins(['base.json' => ['key' => 'base', 'label' => 'Base']])->get('base');

        $this->assertSame([
            'key' => 'base',
            'label' => 'Base',
            'order' => 0,
            'default' => false,
            'tokens' => [],
            'variants' => [],
            'flags' => [],
            'fonts' => ['roles' => [], 'stylesheet' => ''],
            'kind' => 'base',
            'base' => '',
            'months' => null,
        ], $skin);
    }

    /** And a field of the wrong type is replaced rather than passed through. */
    #[DataProvider('malformedFieldProvider')]
    public function testAFieldOfTheWrongTypeIsReplacedWithItsDefault(string $field, mixed $written, mixed $expected): void
    {
        $skin = $this->skins(['base.json' => ['key' => 'base', 'label' => 'Base', $field => $written]])->get('base');

        $this->assertSame($expected, $skin[$field]);
    }

    /**
     * @return array<string, array{0: string, 1: mixed, 2: mixed}>
     */
    public static function malformedFieldProvider(): array
    {
        return [
            'tokens written as a string' => ['tokens', 'primary:#000', []],
            'variants written as a string' => ['variants', 'card', []],
            'flags written as a number' => ['flags', 1, []],
            'an order written as a string' => ['order', '30', 30],
            'a default flag written as a string' => ['default', 'yes', true],
        ];
    }

    /**
     * A bad manifest is skipped and logged, and the skins beside it still load. The storefront must
     * not go down because one JSON file has a trailing comma in it.
     *
     * @param array<string, mixed>|string $bad
     */
    #[DataProvider('badManifestProvider')]
    public function testABadManifestIsSkippedWithoutTakingTheOthersWithIt(mixed $bad): void
    {
        $registry = $this->skins([
            'good.json' => ['key' => 'good', 'label' => 'Good'],
            'bad.json' => $bad,
        ]);

        $this->assertSame(['good'], $registry->keys());
        $this->assertCount(1, $this->warnings);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function badManifestProvider(): array
    {
        return [
            'not JSON at all' => ['{ trailing, }'],
            'JSON that is not an object' => ['"a string"'],
            'no key' => [['label' => 'Nameless']],
            'no label' => [['key' => 'unlabelled']],
            'a key that is not a string' => [['key' => 12, 'label' => 'Numeric']],
        ];
    }

    public function testAnUnknownSkinKeyIsNull(): void
    {
        $this->assertNull($this->skins(['base.json' => ['key' => 'base', 'label' => 'Base']])->get('gone'));
    }

    /**
     * A theme that is not registered, or has no skins directory, is no skins — not a walk over a
     * path that does not exist.
     */
    #[DataProvider('noSkinsProvider')]
    public function testAThemeWithNowhereToLookHasNoSkins(?string $themePath, bool $directoryExists): void
    {
        // Manifests are present on purpose: a guard that let the walk happen anyway would find
        // them, so an empty fixture here would pass whether the guard existed or not.
        $registry = $this->skins(
            ['base.json' => ['key' => 'base', 'label' => 'Base']],
            themePath: $themePath,
            directoryExists: $directoryExists
        );

        $this->assertSame([], $registry->keys());
        $this->assertSame('', $registry->default());
        $this->assertSame(0, $this->directoryReads, 'And the filesystem is not walked to find that out.');
    }

    /** An unregistered theme is answered without asking the filesystem anything at all. */
    public function testAnUnregisteredThemeIsNotProbedOnDisk(): void
    {
        $this->skins(['base.json' => ['key' => 'base', 'label' => 'Base']], themePath: null)->keys();

        $this->assertSame([], $this->directoryChecks);
    }

    /**
     * @return array<string, array{0: string|null, 1: bool}>
     */
    public static function noSkinsProvider(): array
    {
        return [
            'the theme is not registered' => [null, true],
            'there is no skins directory' => [self::THEME_PATH, false],
        ];
    }

    // ── the registry's cache ───────────────────────────────────────────────────────────────────

    /**
     * The discovered set is cached, because it is a directory walk plus a JSON decode per file on a
     * page every shopper loads.
     */
    public function testTheDiscoveredSetIsCached(): void
    {
        $this->skins(['base.json' => ['key' => 'base', 'label' => 'Base']])->keys();

        $this->assertCount(1, $this->cacheSaves);
    }

    public function testTheCacheIsAnInvalidatableTypeRatherThanAPrivateTag(): void
    {
        // The registry used to save through the generic App cache under `nebula_nft_skins`, a tag
        // nothing anywhere cleaned. It appeared in no cache listing and no admin screen, so the only
        // way to pick a new manifest up was a full flush — while reading in the source exactly like
        // targeted invalidation somebody had implemented. Saving through the `collections` type
        // means its own tag is applied, so `cache:clean collections` reaches these entries.
        //
        // No extra tag is passed. A second private one would be back to something nobody cleans.
        $this->skins(['base.json' => ['key' => 'base', 'label' => 'Base']])->keys();

        $this->assertSame([[]], array_map(
            static fn (array $save): array => $save['tags'],
            $this->cacheSaves
        ));
        $this->assertSame('collections', CollectionCache::TYPE_IDENTIFIER);
    }

    /** A cached set is used as it is, without touching the filesystem. */
    public function testACachedSetIsUsedWithoutReadingTheThemeAgain(): void
    {
        $registry = $this->skins(
            ['base.json' => ['key' => 'base', 'label' => 'Base']],
            cached: ['cached' => ['key' => 'cached', 'label' => 'From the cache']]
        );

        $this->assertSame(['cached'], $registry->keys());
        $this->assertSame(0, $this->directoryReads);
    }

    /** A cache entry that decodes to something that is not a map is ignored and rebuilt. */
    public function testACacheEntryThatDecodesToTheWrongShapeIsRebuilt(): void
    {
        $registry = $this->skins(['base.json' => ['key' => 'base', 'label' => 'Base']], cachedRaw: '"a string"');

        $this->assertSame(['base'], $registry->keys());
    }

    /**
     * **Pinned as it stands, and it is the one asymmetry in this class.** A cache entry that will
     * not DECODE throws, because the serializer call around it has no guard — while every manifest
     * on disk is wrapped in one, under a docblock that says a bad file "never breaks the
     * storefront". The protection stops at the cache boundary.
     *
     * It needs a cache entry the configured serializer cannot read, which is not corruption so much
     * as a changed serializer: Magento lets `SerializerInterface` be swapped, and an entry written
     * by the old one outlives the switch. The result is a fatal on every storefront page until the
     * cache is flushed.
     *
     * Recorded rather than fixed: wrapping it is three lines, but it changes what a cache miss means
     * on a live storefront and that is the owner's call.
     */
    public function testACacheEntryTheSerializerCannotReadThrowsRatherThanRebuilding(): void
    {
        $registry = $this->skins(['base.json' => ['key' => 'base', 'label' => 'Base']], cachedRaw: 'not decodable');

        $this->expectException(\InvalidArgumentException::class);
        $registry->keys();
    }

    /** And the filesystem is walked once per request however many questions are asked of it. */
    public function testTheThemeIsWalkedOncePerRequest(): void
    {
        $registry = $this->skins(['base.json' => ['key' => 'base', 'label' => 'Base']]);

        $registry->keys();
        $registry->all();
        $registry->default();
        $registry->get('base');

        $this->assertSame(1, $this->directoryReads);
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    private int $manifestReads = 0;

    private int $directoryReads = 0;

    /** @var list<string> paths the registry asked about before walking anything */
    private array $directoryChecks = [];

    /** @var list<array{tags: list<string>}> */
    private array $cacheSaves = [];

    /**
     * @param array<string, mixed>|null $manifest decoded manifest, or null to use $rawManifest
     */
    private function vite(
        ?array $manifest,
        ?string $themePath = self::THEME_PATH,
        bool $manifestExists = true,
        mixed $rawManifest = ''
    ): ViteManifest {
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            static fn (string $type, string $name): ?string => $type === ComponentRegistrar::THEME
                && $name === self::THEME ? $themePath : null
        );

        $raw = $manifest !== null ? json_encode($manifest) : $rawManifest;

        $file = $this->createStub(File::class);
        $file->method('isExists')->willReturnCallback(
            static fn (string $path): bool => $manifestExists && $path === self::MANIFEST
        );
        $file->method('fileGetContents')->willReturnCallback(
            function () use ($raw): string {
                $this->manifestReads++;

                return (string) $raw;
            }
        );

        $json = $this->createStub(Json::class);
        $json->method('unserialize')->willReturnCallback(
            static function (string $value): mixed {
                $decoded = json_decode($value, true);
                if ($decoded === null && $value !== 'null') {
                    throw new \InvalidArgumentException('Unable to unserialize value.');
                }

                return $decoded;
            }
        );

        return new ViteManifest($this->fallbackDirs($registrar, $file), $file, $json, $this->logger());
    }

    /**
     * A real FallbackDirs over a bare chain (no configured storefront theme), so the NFT
     * fallback is the whole chain and the consumer resolves exactly the one directory it
     * always did.
     */
    private function fallbackDirs(ComponentRegistrarInterface $registrar, File $file): FallbackDirs
    {
        $activeTheme = $this->createStub(ActiveTheme::class);
        $activeTheme->method('chainPaths')->willReturn([]);

        return new FallbackDirs($activeTheme, $registrar, $file);
    }

    /**
     * @param array<string, array<string, mixed>|string> $files filename => decoded manifest, or raw text
     * @param array<string, mixed>|null $cached a decoded cache hit
     */
    private function skins(
        array $files,
        ?string $themePath = self::THEME_PATH,
        bool $directoryExists = true,
        ?array $cached = null,
        ?string $cachedRaw = null
    ): SkinRegistry {
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            static fn (string $type, string $name): ?string => $type === ComponentRegistrar::THEME
                && $name === self::THEME ? $themePath : null
        );

        $file = $this->createStub(File::class);
        $file->method('isDirectory')->willReturnCallback(
            function (string $path) use ($directoryExists): bool {
                $this->directoryChecks[] = $path;

                return $directoryExists && $path === self::SKINS;
            }
        );
        $file->method('readDirectory')->willReturnCallback(
            function () use ($files): array {
                $this->directoryReads++;

                return array_map(static fn (string $name): string => self::SKINS . '/' . $name, array_keys($files));
            }
        );
        $file->method('fileGetContents')->willReturnCallback(
            static function (string $path) use ($files): string {
                $name = basename($path);
                $content = $files[$name] ?? null;

                return is_string($content) ? $content : (string) json_encode($content);
            }
        );

        $serializer = $this->createStub(SerializerInterface::class);
        $serializer->method('unserialize')->willReturnCallback(
            static function (string $value): mixed {
                $decoded = json_decode($value, true);
                if ($decoded === null && $value !== 'null') {
                    throw new \InvalidArgumentException('Unable to unserialize value.');
                }

                return $decoded;
            }
        );
        $serializer->method('serialize')->willReturnCallback(
            static fn (mixed $value): string => (string) json_encode($value)
        );

        $cache = $this->createStub(CollectionCache::class);
        $cache->method('load')->willReturnCallback(
            static function () use ($cached, $cachedRaw): string|false {
                if ($cachedRaw !== null) {
                    return $cachedRaw;
                }

                return $cached === null ? false : (string) json_encode($cached);
            }
        );
        $cache->method('save')->willReturnCallback(
            function (string $data, string $identifier, array $tags = []): bool {
                $this->cacheSaves[] = ['tags' => $tags];

                return true;
            }
        );

        return new SkinRegistry($this->fallbackDirs($registrar, $file), $file, $serializer, $cache, $this->logger(), $registrar);
    }

    private function logger(): LoggerInterface
    {
        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(
            function (string|\Stringable $message): void {
                $this->warnings[] = (string) $message;
            }
        );

        return $logger;
    }
}
