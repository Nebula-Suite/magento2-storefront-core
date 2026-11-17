<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Serialize\SerializerInterface;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Theme\FallbackDirs;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The module side of the skin registry: a module names `Module_Name::skins/<key>.json` in the
 * `skins` DI argument and the manifest joins the theme's skins, with the theme winning per key.
 * Runs against real files in a temp tree, so path resolution is exercised, not stubbed.
 */
class SkinModulePoolTest extends TestCase
{
    private string $root;

    /** @var string[] */
    private array $warnings = [];

    /** @var string[] */
    private array $cacheIds = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nft-skin-pool-' . bin2hex(random_bytes(4));
        $this->write('module/view/frontend/skins/studio.json', ['key' => 'studio', 'label' => 'Studio', 'order' => 5,
            'tokens' => ['--font-heading' => 'Playfair Display, serif']]);
        $this->write('module/view/frontend/skins/midnight.json', ['key' => 'midnight', 'label' => 'Module midnight']);
        $this->write('module/view/frontend/skins/broken.json', 'not json');
        $this->write('theme/Magento_Theme/templates/skins/midnight.json', ['key' => 'midnight', 'label' => 'Theme midnight']);
    }

    protected function tearDown(): void
    {
        (new File())->deleteDirectory($this->root);
    }

    public function testAModuleSkinIsRegisteredAndKeepsItsTokens(): void
    {
        $registry = $this->registry(['studio' => 'Vendor_Skin::skins/studio.json']);

        self::assertSame(['midnight', 'studio'], $registry->keys());
        self::assertSame('Playfair Display, serif', $registry->get('studio')['tokens']['--font-heading']);
    }

    public function testTheThemeWinsAKeyBothDeclare(): void
    {
        $registry = $this->registry(['midnight' => 'Vendor_Skin::skins/midnight.json']);

        self::assertSame('Theme midnight', $registry->get('midnight')['label']);
    }

    public function testAnUnknownKeyIsNullSoAnUninstalledSkinResolvesToNothing(): void
    {
        self::assertNull($this->registry([])->get('studio'));
    }

    public function testBadEntriesAreLoggedAndSkipped(): void
    {
        $registry = $this->registry([
            'gone' => 'Vendor_Gone::skins/gone.json',
            'nomodule' => 'skins/studio.json',
            'missing' => 'Vendor_Skin::skins/missing.json',
            'broken' => 'Vendor_Skin::skins/broken.json',
        ]);

        self::assertSame(['midnight'], $registry->keys());
        self::assertCount(4, $this->warnings);
    }

    public function testAManifestWithoutAKindIsABaseSkinAndOnlySeasonalOnesKeepTheirBase(): void
    {
        $this->write('theme/Magento_Theme/templates/skins/winter.json', ['key' => 'winter', 'label' => 'Winter',
            'kind' => 'seasonal', 'base' => ' midnight ']);
        $this->write('theme/Magento_Theme/templates/skins/odd.json', ['key' => 'odd', 'label' => 'Odd',
            'kind' => 'holiday', 'base' => 'midnight']);
        $registry = $this->registry([]);

        self::assertSame(['seasonal', 'midnight'], [$registry->get('winter')['kind'], $registry->get('winter')['base']]);
        self::assertSame(['base', ''], [$registry->get('odd')['kind'], $registry->get('odd')['base']]);
        self::assertSame(['base', ''], [$registry->get('midnight')['kind'], $registry->get('midnight')['base']]);
    }

    public function testASeasonalSkinKeepsAValidMonthRangeAndOthersHaveNone(): void
    {
        $this->write('theme/Magento_Theme/templates/skins/winter.json', ['key' => 'winter', 'label' => 'Winter',
            'kind' => 'seasonal', 'base' => 'midnight', 'months' => ['from' => 11, 'to' => 2]]);
        $this->write('theme/Magento_Theme/templates/skins/sale.json', ['key' => 'sale', 'label' => 'Sale',
            'kind' => 'seasonal', 'base' => 'midnight', 'months' => ['from' => 0, 'to' => 13]]);
        $this->write('theme/Magento_Theme/templates/skins/always.json', ['key' => 'always', 'label' => 'Always',
            'kind' => 'seasonal', 'base' => 'midnight']);
        $this->write('theme/Magento_Theme/templates/skins/plain.json', ['key' => 'plain', 'label' => 'Plain',
            'months' => ['from' => 1, 'to' => 3]]);
        $registry = $this->registry([]);

        self::assertSame(['from' => 11, 'to' => 2], $registry->get('winter')['months']);
        self::assertNull($registry->get('sale')['months']);
        self::assertNull($registry->get('always')['months']);
        self::assertNull($registry->get('plain')['months'], 'Only a seasonal skin has a season.');
        self::assertCount(1, $this->warnings, 'The out of range months are logged.');
    }

    public function testAMonthRangeMayWrapOverTheNewYear(): void
    {
        $winter = ['from' => 11, 'to' => 2];
        $summer = ['from' => 6, 'to' => 8];

        self::assertSame(
            [true, true, true, false, false],
            array_map(static fn (int $m): bool => SkinRegistry::inMonths($winter, $m), [11, 1, 2, 3, 10])
        );
        self::assertSame(
            [true, true, false, false],
            array_map(static fn (int $m): bool => SkinRegistry::inMonths($summer, $m), [6, 8, 5, 9])
        );
    }

    public function testDeclaredFontsAreNormalisedAndBadEntriesDropped(): void
    {
        $this->write('module/view/frontend/skins/fonts.json', ['key' => 'fonts', 'label' => 'Fonts', 'fonts' => [
            'body' => ['family' => 'Manrope', 'fallbacks' => ['system-ui', 'sans-serif', '"quoted"'],
                'preload' => ['Vendor_Skin::fonts/manrope.woff2', 'Vendor_Skin::fonts/manrope.ttf', 'https://cdn.example/x.woff2']],
            'heading' => ['family' => 'Cormorant Garamond'],
            'accent' => ['family' => 'x;}body{'],
            'display' => ['family' => 'Ignored'],
            'stylesheet' => 'https://cdn.example/fonts.css',
        ]]);

        $fonts = $this->registry(['fonts' => 'Vendor_Skin::skins/fonts.json'])->get('fonts')['fonts'];

        self::assertSame([
            'body' => ['family' => 'Manrope', 'fallbacks' => ['system-ui', 'sans-serif'],
                'preload' => ['Vendor_Skin::fonts/manrope.woff2']],
            'heading' => ['family' => 'Cormorant Garamond', 'fallbacks' => [], 'preload' => []],
        ], $fonts['roles']);
        self::assertSame('', $fonts['stylesheet'], 'Only fonts.googleapis.com may serve a remote stylesheet.');
        self::assertCount(2, $this->warnings, 'The unusable accent family and the foreign stylesheet are logged.');
    }

    public function testAGoogleStylesheetIsKeptAndASkinWithoutFontsHasNone(): void
    {
        $url = 'https://fonts.googleapis.com/css2?family=Manrope&display=swap';
        $this->write('module/view/frontend/skins/google.json', ['key' => 'google', 'label' => 'Google',
            'fonts' => ['stylesheet' => $url]]);

        $registry = $this->registry(['google' => 'Vendor_Skin::skins/google.json']);

        self::assertSame($url, $registry->get('google')['fonts']['stylesheet']);
        self::assertSame(['roles' => [], 'stylesheet' => ''], $registry->get('midnight')['fonts']);
    }

    public function testAFontRoleWithAProviderGetsNormalisedDownloadSettings(): void
    {
        $this->write('module/view/frontend/skins/dl.json', ['key' => 'dl', 'label' => 'Download', 'fonts' => [
            'body' => ['family' => 'Manrope', 'provider' => 'fontsource', 'weights' => [400, '700', 450, 'bold'],
                'styles' => ['italic', 'oblique'], 'subsets' => ['latin', 'Bad Subset']],
            'heading' => ['family' => 'Lora', 'provider' => 'fontsource'],
            'accent' => ['family' => 'Karla', 'provider' => 'google'],
        ]]);

        $roles = $this->registry(['dl' => 'Vendor_Skin::skins/dl.json'])->get('dl')['fonts']['roles'];

        self::assertSame(
            ['provider' => 'fontsource', 'weights' => [400, 700], 'styles' => ['italic'], 'subsets' => ['latin'], 'fallback' => false],
            $roles['body']['download']
        );
        self::assertSame(
            ['provider' => 'fontsource', 'weights' => [400], 'styles' => ['normal'], 'subsets' => ['latin'], 'fallback' => false],
            $roles['heading']['download']
        );
        self::assertArrayNotHasKey('download', $roles['accent']);
        self::assertCount(1, $this->warnings);
    }

    public function testADownloadedRoleGetsAFallbackFaceUnlessItOptsOutOrHasNoKnownFallback(): void
    {
        $this->write('module/view/frontend/skins/fb.json', ['key' => 'fb', 'label' => 'Fallback', 'fonts' => [
            'body' => ['family' => 'Manrope', 'provider' => 'fontsource', 'fallbacks' => ['system-ui', 'sans-serif']],
            'heading' => ['family' => 'Lora', 'provider' => 'fontsource', 'fallbacks' => ['serif'], 'adjustFallback' => false],
            'accent' => ['family' => 'Pacifico', 'provider' => 'fontsource', 'fallbacks' => ['cursive']],
        ]]);

        $roles = $this->registry(['fb' => 'Vendor_Skin::skins/fb.json'])->get('fb')['fonts']['roles'];

        self::assertSame([true, false, false], array_map(
            static fn (array $role): bool => $role['download']['fallback'],
            [$roles['body'], $roles['heading'], $roles['accent']]
        ));
    }

    public function testModuleOfNamesTheModuleThatShipsASkin(): void
    {
        $registry = $this->registry(['studio' => 'Vendor_Skin::skins/studio.json']);

        self::assertSame('Vendor_Skin', $registry->moduleOf('studio'));
        self::assertNull($registry->moduleOf('midnight'));
    }

    public function testThePoolIsPartOfTheCacheId(): void
    {
        $this->registry([])->keys();
        $this->registry(['studio' => 'Vendor_Skin::skins/studio.json'])->keys();

        self::assertCount(2, array_unique($this->cacheIds));
    }

    /**
     * @param array<string,string> $pool
     */
    private function registry(array $pool): SkinRegistry
    {
        $dirs = $this->createStub(FallbackDirs::class);
        $dirs->method('dirs')->willReturn([$this->root . '/theme']);
        $dirs->method('fingerprint')->willReturn('chain');

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            fn (string $type, string $name): ?string => $type === ComponentRegistrar::MODULE && $name === 'Vendor_Skin'
                ? $this->root . '/module'
                : null,
        );

        $serializer = $this->createStub(SerializerInterface::class);
        $serializer->method('unserialize')->willReturnCallback(static function (string $raw): mixed {
            return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        });
        $serializer->method('serialize')->willReturnCallback(static fn (mixed $v): string => (string) json_encode($v));

        $cache = $this->createStub(CollectionCache::class);
        $cache->method('load')->willReturnCallback(function (string $id): false {
            $this->cacheIds[] = $id;

            return false;
        });

        $logger = $this->createStub(LoggerInterface::class);
        $logger->method('warning')->willReturnCallback(function (string|\Stringable $message): void {
            $this->warnings[] = (string) $message;
        });

        return new SkinRegistry($dirs, new File(), $serializer, $cache, $logger, $registrar, $pool);
    }

    /**
     * @param array<string,mixed>|string $content
     */
    private function write(string $path, array|string $content): void
    {
        $full = $this->root . '/' . $path;
        if (!is_dir(dirname($full))) {
            mkdir(dirname($full), 0777, true);
        }
        file_put_contents($full, is_string($content) ? $content : json_encode($content));
    }
}
