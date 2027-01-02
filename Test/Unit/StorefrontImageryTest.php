<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Phrase\Renderer\Placeholder;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Swatches\Helper\Data as SwatchHelper;
use Magento\Swatches\Helper\Media as SwatchMedia;
use Magento\Theme\ViewModel\Block\Html\Header\LogoPathResolver;
use Magento\Theme\ViewModel\Block\Html\Header\LogoSizeResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\StorefrontCore\ViewModel\CategoryBanner;
use Nebula\StorefrontCore\Model\MediaImageSize;
use Nebula\StorefrontCore\ViewModel\Logo;
use Nebula\StorefrontCore\Model\QtyLeft;
use Nebula\StorefrontCore\ViewModel\SwatchData;

/**
 * The three view models that decide what pictures the storefront shows: the store logo, the
 * category banner, and the swatches on a configurable PDP.
 *
 * What binds them is that all three are the last step before a URL reaches an <img>, and all
 * three lean on optional modules to produce that URL. The failure they must not have is the
 * one an integration test would never see: emitting a broken or empty src rather than nothing.
 * A logo whose file was deleted, a category whose image attribute is unset, an unbuilt image
 * optimiser — each has to degrade to the wordmark, to no banner, to the original URL. So the
 * fallbacks are the subject here, not the happy path.
 */
final class StorefrontImageryTest extends TestCase
{
    /**
     * Media-relative paths the fake media directory reports as existing.
     *
     * @var list<string>
     */
    private array $mediaFiles = [];

    /**
     * Config path => value, read through the stubbed ScopeConfig.
     *
     * @var array<string, string|null>
     */
    private array $config = [];

    /**
     * Config path => scope the view model asked for; every read must be store-scoped.
     *
     * @var array<string, string>
     */
    private array $scopes = [];

    /**
     * Each optimiser call, as [url, params].
     *
     * @var list<array{string, array<string, mixed>}>
     */
    private array $optimised = [];

    private int $directoryReads = 0;
    private int $stockReads = 0;
    private int $objectManagerGets = 0;

    protected function setUp(): void
    {
        // lowStockMap renders a Phrase; without a renderer the cast is a fatal, not a failure.
        Phrase::setRenderer(new Placeholder());
        $this->mediaFiles = [];
        $this->config = [];
        $this->scopes = [];
        $this->optimised = [];
        $this->directoryReads = 0;
        $this->stockReads = 0;
        $this->objectManagerGets = 0;
    }

    /**
     * The optional Nebula image module is a soft dependency resolved by class_exists, so in a
     * standalone clone (no host install on the autoloader) the optimiser branch cannot run at
     * all. That is a supported configuration, not a failure — skip rather than fail there.
     */
    private function requireOptimiser(): void
    {
        if (!class_exists(\Nebula\Image\ViewModel\Image::class)) {
            self::markTestSkipped('Nebula_Image is not on the autoloader (standalone clone).');
        }
    }

    private function requireHero(): void
    {
        if (!class_exists(\Nebula\CategoryHero\ViewModel\CategoryHero::class)) {
            self::markTestSkipped('Nebula_CategoryHero is not on the autoloader (standalone clone).');
        }
    }

    private function requireFocal(): void
    {
        if (!class_exists(\Nebula\CmsFrontend\ViewModel\FocalPosition::class)) {
            self::markTestSkipped('Nebula_CmsFrontend is not on the autoloader (standalone clone).');
        }
    }

    // ---------------------------------------------------------------- harness

    private function scopeConfig(): ScopeConfigInterface
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            function (string $path, string $scope = 'default', $scopeCode = null) {
                $this->scopes[$path] = $scope;

                return $this->config[$path] ?? null;
            }
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            function (string $path, string $scope = 'default', $scopeCode = null): bool {
                $this->scopes[$path] = $scope;

                return (bool) ($this->config[$path] ?? false);
            }
        );

        return $scopeConfig;
    }

    /** An object manager that hands back $service for any request, or throws $error. */
    private function objectManager(?object $service, ?\Throwable $error = null): ObjectManagerInterface
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            function (string $type) use ($service, $error) {
                $this->objectManagerGets++;
                if ($error !== null) {
                    throw $error;
                }

                return $service ?? new \stdClass();
            }
        );

        return $objectManager;
    }

    /** A stand-in for Qoliber's image view model: records its arguments, returns a marked URL. */
    private function optimiser(?\Throwable $error = null): object
    {
        /** @param array<string, mixed> $params */
        $record = function (string $url, array $params): void {
            $this->optimised[] = [$url, $params];
        };

        return new class ($record, $error) {
            public function __construct(private readonly \Closure $record, private readonly ?\Throwable $error)
            {
            }

            /** @param array<string, mixed> $params */
            public function url(string $url, array $params = []): string
            {
                ($this->record)($url, $params);
                if ($this->error !== null) {
                    throw $this->error;
                }

                return $url . '?opt=' . http_build_query($params);
            }
        };
    }

    private function storeManager(
        string $mediaBase = 'https://shop.test/media/',
        string $linkBase = 'https://shop.test/',
        ?\Throwable $error = null
    ): StoreManagerInterface {
        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturnCallback(
            static fn (string $type = UrlInterface::URL_TYPE_LINK, $secure = null): string
                => $type === UrlInterface::URL_TYPE_MEDIA ? $mediaBase : $linkBase
        );

        $storeManager = $this->createStub(StoreManagerInterface::class);
        if ($error !== null) {
            $storeManager->method('getStore')->willThrowException($error);
        } else {
            $storeManager->method('getStore')->willReturn($store);
        }

        return $storeManager;
    }

    private function filesystem(?\Throwable $error = null): Filesystem
    {
        $media = $this->createStub(ReadInterface::class);
        $media->method('isFile')->willReturnCallback(
            fn (string $path): bool => in_array(ltrim($path, '/'), $this->mediaFiles, true)
        );

        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturnCallback(
            function (string $code) use ($media, $error): ReadInterface {
                $this->directoryReads++;
                self::assertSame(DirectoryList::MEDIA, $code, 'the logo lives in media, not anywhere else');
                if ($error !== null) {
                    throw $error;
                }

                return $media;
            }
        );

        return $filesystem;
    }

    private function makeLogo(
        ?string $logoPath = null,
        ?object $optimiser = null,
        ?int $width = null,
        ?int $height = null,
        ?\Throwable $storeError = null,
        ?\Throwable $filesystemError = null
    ): Logo {
        $pathResolver = $this->createStub(LogoPathResolver::class);
        $pathResolver->method('getPath')->willReturn($logoPath);

        $sizeResolver = $this->createStub(LogoSizeResolver::class);
        $sizeResolver->method('getWidth')->willReturn($width);
        $sizeResolver->method('getHeight')->willReturn($height);

        return new Logo(
            $this->scopeConfig(),
            $this->storeManager(error: $storeError),
            $this->filesystem($filesystemError),
            $pathResolver,
            $sizeResolver,
            new MediaImageSize($this->filesystem($filesystemError), $this->storeManager(error: $storeError)),
            $this->objectManager($optimiser, $optimiser === null ? new \RuntimeException('absent') : null)
        );
    }

    /**
     * Category is a DataObject: getName and getImageUrl cannot be doubled, and the real
     * constructor wants half of Magento. A subclass with an empty constructor is the seam.
     */
    private function category(?int $id, string $name = '', mixed $imageUrl = ''): Category
    {
        return new class ($id, $name, $imageUrl) extends Category {
            public function __construct(
                private readonly ?int $categoryId,
                private readonly string $categoryName,
                private readonly mixed $imageUrl
            ) {
            }

            public function getId()
            {
                return $this->categoryId;
            }

            public function getName()
            {
                return $this->categoryName;
            }

            public function getImageUrl($attributeCode = 'image')
            {
                if ($this->imageUrl instanceof \Throwable) {
                    throw $this->imageUrl;
                }

                return $this->imageUrl;
            }
        };
    }

    private function makeBanner(?object $service, ?\Throwable $error = null): CategoryBanner
    {
        return new CategoryBanner($this->objectManager($service, $error), $this->createStub(Resolver::class));
    }

    /** A stand-in for Qoliber's category hero view model. */
    private function hero(string $html, ?\Throwable $error = null, bool $autoFilled = false): object
    {
        return new class ($html, $error, $autoFilled) {
            /** @var list<int> */
            public array $seen = [];

            public function __construct(
                private readonly string $html,
                private readonly ?\Throwable $error,
                private readonly bool $autoFilled
            ) {
            }

            public function isAutoFilled(int $categoryId): bool
            {
                return $this->autoFilled;
            }

            public function html(int $categoryId): string
            {
                $this->seen[] = $categoryId;
                if ($this->error !== null) {
                    throw $this->error;
                }

                return $this->html;
            }
        };
    }

    /** @param array<int|string, int|float|null> $quantities simple product id => qty left, null = unmanaged */
    private function makeSwatchData(array $quantities = [], ?int $threshold = null): SwatchData
    {
        if ($threshold !== null) {
            $this->config['cataloginventory/options/stock_threshold_qty'] = (string) $threshold;
        }

        $media = $this->createStub(SwatchMedia::class);
        $media->method('getSwatchAttributeImage')->willReturnCallback(
            static fn (string $type, string $file): string => '/media/swatch/' . $type . $file
        );

        // QtyLeft is the count core shows (its own tests cover MSI and the legacy rule); here it is
        // the per-variant number, null meaning stock is not managed.
        $qtyLeft = $this->createStub(QtyLeft::class);
        $qtyLeft->method('get')->willReturnCallback(
            function (Product $variant) use ($quantities): ?float {
                $this->stockReads++;
                $id = (int) $variant->getId();
                if (!array_key_exists($id, $quantities)) {
                    return 0.0;
                }

                return $quantities[$id] === null ? null : (float) $quantities[$id];
            }
        );

        $swatchHelper = $this->createStub(SwatchHelper::class);
        $swatchHelper->method('getSwatchesByOptionsId')->willReturn([]);

        return new SwatchData($media, $qtyLeft, $this->scopeConfig(), $swatchHelper, $this->createStub(EavConfig::class));
    }

    /**
     * @param int[] $ids
     * @return Product[]
     */
    private function variants(array $ids): array
    {
        return array_map(static function (int $id): Product {
            $product = (new \ReflectionClass(Product::class))->newInstanceWithoutConstructor();
            $product->setData('entity_id', $id);

            return $product;
        }, $ids);
    }

    // ------------------------------------------------------------------ Logo

    public function testAnUnconfiguredLogoResolvesToNothingSoThePartialFallsBackToTheWordmark(): void
    {
        self::assertSame('', $this->makeLogo(null)->src());
        self::assertFalse($this->makeLogo(null)->hasImage());
    }

    public function testAnEmptyLogoPathResolvesToNothing(): void
    {
        self::assertSame('', $this->makeLogo('')->src());
    }

    public function testALogoWhoseFileHasBeenDeletedResolvesToNothingRatherThanABrokenImage(): void
    {
        $this->mediaFiles = ['logo/other.png'];

        $logo = $this->makeLogo('logo/store.png');

        self::assertSame('', $logo->src(), 'a configured but missing file must not reach the browser');
        self::assertFalse($logo->hasImage());
    }

    public function testAConfiguredLogoBecomesAMediaUrl(): void
    {
        $this->mediaFiles = ['logo/store.svg'];

        $logo = $this->makeLogo('logo/store.svg');

        self::assertSame('https://shop.test/media/logo/store.svg', $logo->src());
        self::assertTrue($logo->hasImage());
    }

    public function testTheMediaBaseAndThePathAreJoinedByExactlyOneSlash(): void
    {
        $this->mediaFiles = ['logo/store.svg'];

        // The base ends in a slash and the path starts with one: naive concatenation doubles it.
        self::assertSame('https://shop.test/media/logo/store.svg', $this->makeLogo('/logo/store.svg')->src());
    }

    #[DataProvider('unoptimisableProvider')]
    public function testVectorAndIconLogosAreServedUntouched(string $file): void
    {
        $this->requireOptimiser();
        $this->mediaFiles = ['logo/' . $file];

        $src = $this->makeLogo('logo/' . $file, $this->optimiser())->src();

        self::assertSame('https://shop.test/media/logo/' . $file, $src);
        self::assertSame([], $this->optimised, 'resizing a vector or an icon is at best pointless');
    }

    /** @return array<string, array{string}> */
    public static function unoptimisableProvider(): array
    {
        return [
            'svg' => ['store.svg'],
            'ico' => ['store.ico'],
            'no extension' => ['store'],
            'unknown extension' => ['store.bmp'],
        ];
    }

    #[DataProvider('optimisableProvider')]
    public function testRasterLogosAreRoutedThroughTheOptimiser(string $file): void
    {
        $this->requireOptimiser();
        $this->mediaFiles = ['logo/' . $file];

        $src = $this->makeLogo('logo/' . $file, $this->optimiser())->src();

        self::assertStringContainsString('?opt=', $src);
        self::assertCount(1, $this->optimised);
    }

    /** @return array<string, array{string}> */
    public static function optimisableProvider(): array
    {
        return [
            'jpg' => ['store.jpg'],
            'jpeg' => ['store.jpeg'],
            'png' => ['store.png'],
            'gif' => ['store.gif'],
            'webp' => ['store.webp'],
            'avif' => ['store.avif'],
            'uppercase extension' => ['store.PNG'],
        ];
    }

    public function testTheLogoIsOptimisedToARetinaWidthAtItsOwnAspect(): void
    {
        $this->requireOptimiser();
        $this->mediaFiles = ['logo/store.png'];

        $this->makeLogo('logo/store.png', $this->optimiser())->src();

        [$url, $params] = $this->optimised[0];
        self::assertSame('https://shop.test/media/logo/store.png', $url);
        self::assertSame(400, $params['width'], 'the header caps at ~200px, so 400 is the 2x source');
        self::assertSame('contain', $params['fit'], 'a logo cropped to fill would lose its edges');
        self::assertSame('auto', $params['format']);
        self::assertArrayNotHasKey('height', $params, 'the logo keeps its own aspect ratio');
    }

    public function testAFailingOptimiserFallsBackToTheOriginalUrl(): void
    {
        $this->requireOptimiser();
        $this->mediaFiles = ['logo/store.png'];

        $src = $this->makeLogo('logo/store.png', $this->optimiser(new \RuntimeException('convert failed')))->src();

        self::assertSame('https://shop.test/media/logo/store.png', $src);
    }

    public function testAnAbsentOptimiserFallsBackToTheOriginalUrl(): void
    {
        $this->mediaFiles = ['logo/store.png'];

        self::assertSame('https://shop.test/media/logo/store.png', $this->makeLogo('logo/store.png')->src());
    }

    public function testTheOptimiserIsResolvedOnceEvenWhenItIsUnavailable(): void
    {
        $this->mediaFiles = ['logo/store.png'];
        $logo = $this->makeLogo('logo/store.png');

        $logo->src();
        $logo->src();
        $logo->src();

        self::assertLessThanOrEqual(1, $this->objectManagerGets, 'a failed lookup must not be retried per call');
    }

    public function testTheMediaDirectoryIsOpenedOnce(): void
    {
        $this->mediaFiles = ['logo/store.svg'];
        $logo = $this->makeLogo('logo/store.svg');

        $logo->src();
        $logo->src();

        self::assertSame(1, $this->directoryReads);
    }

    public function testAnUnreadableFilesystemResolvesToNothingRatherThanBubbling(): void
    {
        $this->mediaFiles = ['logo/store.svg'];

        self::assertSame(
            '',
            $this->makeLogo('logo/store.svg', filesystemError: new \RuntimeException('no media dir'))->src()
        );
    }

    public function testAnUnresolvableStoreResolvesToNothingRatherThanBubbling(): void
    {
        $this->mediaFiles = ['logo/store.svg'];

        self::assertSame(
            '',
            $this->makeLogo('logo/store.svg', storeError: new \RuntimeException('no store'))->src()
        );
    }

    public function testTheConfiguredAltTextWins(): void
    {
        $this->config['design/header/logo_alt'] = 'Acme Supplies';
        $this->config['general/store_information/name'] = 'Acme';

        self::assertSame('Acme Supplies', $this->makeLogo()->alt());
    }

    #[DataProvider('blankAltProvider')]
    public function testABlankAltFallsBackToTheStoreName(?string $alt): void
    {
        $this->config['design/header/logo_alt'] = $alt;
        $this->config['general/store_information/name'] = 'Acme';

        self::assertSame('Acme', $this->makeLogo()->alt());
    }

    /** @return array<string, array{string|null}> */
    public static function blankAltProvider(): array
    {
        return ['unset' => [null], 'empty' => [''], 'whitespace' => ["  \t "]];
    }

    public function testTheStoreNameIsTrimmed(): void
    {
        $this->config['general/store_information/name'] = "  Acme \n";

        self::assertSame('Acme', $this->makeLogo()->storeName());
    }

    public function testAnUnsetStoreNameIsAnEmptyStringNotTheWordNull(): void
    {
        self::assertSame('', $this->makeLogo()->storeName());
    }

    public function testTheConfiguredDimensionsArePassedThrough(): void
    {
        $logo = $this->makeLogo(width: 180, height: 40);

        self::assertSame(180, $logo->width());
        self::assertSame(40, $logo->height());
    }

    public function testUnsetDimensionsStayNullSoThePartialCanOmitTheAttributes(): void
    {
        $logo = $this->makeLogo();

        self::assertNull($logo->width());
        self::assertNull($logo->height());
    }

    public function testTheHomeLinkIsTheStoreBaseUrl(): void
    {
        self::assertSame('https://shop.test/', $this->makeLogo()->homeUrl());
    }

    public function testTheHomeLinkFallsBackToTheRootWhenNoStoreResolves(): void
    {
        self::assertSame('/', $this->makeLogo(storeError: new \RuntimeException('no store'))->homeUrl());
    }

    #[DataProvider('flagProvider')]
    public function testTheLogoFlagsReadTheirOwnConfigPathAtStoreScope(string $method, string $path): void
    {
        $logo = $this->makeLogo();
        self::assertFalse($logo->{$method}(), 'every logo flag is off unless the merchant turns it on');

        $this->config[$path] = '1';
        self::assertTrue($this->makeLogo()->{$method}());
        self::assertSame('store', $this->scopes[$path], 'logo settings are per store view');
    }

    /** @return array<string, array{string, string}> */
    public static function flagProvider(): array
    {
        return [
            'header monochrome' => ['headerMonochrome', 'nebula_storefront/logo/header_monochrome'],
            'footer enabled' => ['footerEnabled', 'nebula_storefront/logo/footer_enabled'],
            'footer monochrome' => ['footerMonochrome', 'nebula_storefront/logo/footer_monochrome'],
        ];
    }

    public function testTheDarkLogoIsNullWhenUnsetSoTheLightOneIsUsedInBothSchemes(): void
    {
        self::assertNull($this->makeLogo()->darkSrc());
    }

    public function testTheDarkLogoResolvesUnderTheStandardLogoUploadDirectory(): void
    {
        $this->config['nebula_storefront/logo/dark_src'] = 'dark.svg';
        $this->mediaFiles = ['logo/dark.svg'];

        self::assertSame('https://shop.test/media/logo/dark.svg', $this->makeLogo()->darkSrc());
    }

    public function testADarkLogoWhoseFileIsMissingIsNullRatherThanAnEmptyString(): void
    {
        $this->config['nebula_storefront/logo/dark_src'] = 'dark.svg';

        self::assertNull($this->makeLogo()->darkSrc(), 'the partial branches on null, not on emptiness');
    }

    public function testADisabledFooterLogoIsEmptyEvenWhenBothSourcesAreConfigured(): void
    {
        $this->config['nebula_storefront/logo/footer_src'] = 'footer.svg';
        $this->mediaFiles = ['logo/footer.svg', 'logo/store.svg'];

        self::assertSame('', $this->makeLogo('logo/store.svg')->footerSrc());
    }

    public function testTheFooterLogoPrefersItsOwnUpload(): void
    {
        $this->config['nebula_storefront/logo/footer_enabled'] = '1';
        $this->config['nebula_storefront/logo/footer_src'] = 'footer.svg';
        $this->mediaFiles = ['logo/footer.svg', 'logo/store.svg'];

        self::assertSame('https://shop.test/media/logo/footer.svg', $this->makeLogo('logo/store.svg')->footerSrc());
    }

    public function testTheFooterLogoFallsBackToTheHeaderLogo(): void
    {
        $this->config['nebula_storefront/logo/footer_enabled'] = '1';
        $this->mediaFiles = ['logo/store.svg'];

        self::assertSame('https://shop.test/media/logo/store.svg', $this->makeLogo('logo/store.svg')->footerSrc());
    }

    public function testAFooterLogoWhoseFileIsMissingFallsBackToTheHeaderLogo(): void
    {
        $this->config['nebula_storefront/logo/footer_enabled'] = '1';
        $this->config['nebula_storefront/logo/footer_src'] = 'gone.svg';
        $this->mediaFiles = ['logo/store.svg'];

        self::assertSame('https://shop.test/media/logo/store.svg', $this->makeLogo('logo/store.svg')->footerSrc());
    }

    public function testAnEnabledFooterLogoWithNothingConfiguredAnywhereIsEmpty(): void
    {
        $this->config['nebula_storefront/logo/footer_enabled'] = '1';

        self::assertSame('', $this->makeLogo()->footerSrc(), 'the footer falls back to the wordmark');
    }

    public function testTheAltAndStoreNameAreReadAtStoreScope(): void
    {
        $this->makeLogo()->alt();

        self::assertSame('store', $this->scopes['design/header/logo_alt']);
        self::assertSame('store', $this->scopes['general/store_information/name']);
    }

    // -------------------------------------------------------- CategoryBanner

    public function testABannerForAnUnsavedCategoryIsEmpty(): void
    {
        $banner = $this->makeBanner($this->hero('<div>hero</div>'));

        self::assertSame('', $banner->heroHtml($this->category(null)));
        self::assertSame(0, $this->objectManagerGets, 'no id means nothing to render, so nothing is resolved');
    }

    public function testTheBannerStaysCentredWhenTheFocalModuleIsAbsent(): void
    {
        $banner = $this->makeBanner(null, new \RuntimeException('not wired'));

        self::assertSame('', $banner->focalPosition($this->category(7, 'Tops', 'https://x/media/a.jpg')));
    }

    public function testTheBannerUsesTheAssetFocalPositionForItsImage(): void
    {
        $this->requireFocal();
        $focal = new class {
            /** @var list<string> */
            public array $seen = [];

            public function position(string $reference): string
            {
                $this->seen[] = $reference;

                return '50% 20%';
            }
        };

        $banner = $this->makeBanner($focal);

        self::assertSame('50% 20%', $banner->focalPosition($this->category(7, 'Tops', 'https://x/media/a.jpg')));
        self::assertSame(['https://x/media/a.jpg'], $focal->seen);
    }

    public function testAFailingFocalLookupLeavesTheBannerCentred(): void
    {
        $this->requireFocal();
        $focal = new class {
            public function position(string $reference): string
            {
                throw new \RuntimeException('focal blew up');
            }
        };

        self::assertSame('', $this->makeBanner($focal)->focalPosition($this->category(7, 'Tops', 'https://x/a.jpg')));
    }

    public function testTheHeroModuleRendersTheBannerWhenItIsInstalled(): void
    {
        $this->requireHero();
        $hero = $this->hero('<div class="hero">Summer</div>');

        self::assertSame(
            '<div class="hero">Summer</div>',
            $this->makeBanner($hero)->heroHtml($this->category(7))
        );
        self::assertSame([7], $hero->seen, 'the hero is asked for this category, by id');
    }

    public function testAFilledHeroStandsInForTheCategoryTitle(): void
    {
        $this->requireHero();
        $banner = $this->makeBanner($this->hero('<div>hero</div>'));

        self::assertTrue($banner->heroFilled($this->category(7)));
    }

    public function testOnlyAHeroWithAnH1TakesOverThePageHeading(): void
    {
        $this->requireHero();

        self::assertTrue($this->makeBanner($this->hero('<section><h1 class="x">Skis</h1></section>'))->heroHasHeading($this->category(7)));
        self::assertFalse($this->makeBanner($this->hero('<section><h2>Skis</h2></section>'))->heroHasHeading($this->category(7)));
        self::assertFalse($this->makeBanner($this->hero(''))->heroHasHeading($this->category(7)));
    }

    public function testNoHeroKeepsTheCategoryTitle(): void
    {
        self::assertFalse($this->makeBanner($this->hero(''))->heroFilled($this->category(7)));
        self::assertFalse($this->makeBanner(null, new \RuntimeException('not wired'))->heroFilled($this->category(7)));
    }

    public function testAnAutoFilledHeroIsReportedSoTheDescriptionStaysOutFromUnderIt(): void
    {
        $this->requireHero();
        $banner = $this->makeBanner($this->hero('<div>hero</div>', null, true));

        self::assertTrue($banner->heroAutoFilled($this->category(7)));
    }

    public function testAnAuthoredHeroIsNotReportedAsAutoFilled(): void
    {
        $this->requireHero();
        $banner = $this->makeBanner($this->hero('<div>hero</div>', null, false));

        self::assertFalse($banner->heroAutoFilled($this->category(7)));
    }

    public function testWithoutAFilledHeroNothingIsAutoFilled(): void
    {
        $this->requireHero();
        self::assertFalse($this->makeBanner($this->hero('', null, true))->heroAutoFilled($this->category(7)));
        self::assertFalse($this->makeBanner(null, new \RuntimeException('not wired'))->heroAutoFilled($this->category(7)));
    }

    public function testAHeroModuleThatCannotTellIsNeverAutoFilled(): void
    {
        $this->requireHero();
        $legacy = new class {
            public function html(int $categoryId): string
            {
                return '<div>hero</div>';
            }
        };

        self::assertFalse($this->makeBanner($legacy)->heroAutoFilled($this->category(7)));
    }

    public function testAFailingHeroLeavesTheBannerEmptyRatherThanBreakingTheCategoryPage(): void
    {
        $this->requireHero();

        self::assertSame(
            '',
            $this->makeBanner($this->hero('x', new \RuntimeException('hero blew up')))->heroHtml($this->category(7))
        );
    }

    public function testAnUnresolvableHeroLeavesTheBannerEmpty(): void
    {
        $banner = $this->makeBanner(null, new \RuntimeException('not wired'));

        self::assertSame('', $banner->heroHtml($this->category(7)));
    }

    public function testTheHeroIsResolvedOnceAcrossRepeatedRenders(): void
    {
        $banner = $this->makeBanner(null, new \RuntimeException('not wired'));

        $banner->heroHtml($this->category(7));
        $banner->heroHtml($this->category(8));
        $banner->heroHtml($this->category(9));

        self::assertLessThanOrEqual(1, $this->objectManagerGets);
    }

    public function testACategoryWithNoImageHasNoBanner(): void
    {
        $banner = $this->makeBanner(null);
        $category = $this->category(7, 'Shoes', '');

        self::assertFalse($banner->has($category));
        self::assertSame('', $banner->src($category));
        self::assertSame('', $banner->srcset($category));
    }

    #[DataProvider('nonStringImageProvider')]
    public function testANonStringImageAttributeIsTreatedAsNoImage(mixed $value): void
    {
        // getImageUrl returns false on some paths and null on others; neither belongs in a src.
        self::assertFalse($this->makeBanner(null)->has($this->category(7, 'Shoes', $value)));
    }

    /** @return array<string, array{mixed}> */
    public static function nonStringImageProvider(): array
    {
        return ['false' => [false], 'null' => [null]];
    }

    public function testAThrowingImageAttributeIsTreatedAsNoImage(): void
    {
        $category = $this->category(7, 'Shoes', new \RuntimeException('attribute not loaded'));

        self::assertSame('', $this->makeBanner(null)->imageUrl($category));
        self::assertFalse($this->makeBanner(null)->has($category));
    }

    public function testACategoryWithAnImageHasABanner(): void
    {
        $category = $this->category(7, 'Shoes', 'https://shop.test/media/catalog/category/s.jpg');

        self::assertTrue($this->makeBanner(null)->has($category));
    }

    public function testTheBannerAltIsTheCategoryName(): void
    {
        self::assertSame('Running Shoes', $this->makeBanner(null)->alt($this->category(7, 'Running Shoes')));
    }

    public function testTheDefaultSrcIsTheLargestDerivativeSoTheFallbackIsNotTheBlurriestOne(): void
    {
        $this->requireOptimiser();
        $category = $this->category(7, 'Shoes', 'https://shop.test/media/c.jpg');

        $this->makeBanner($this->optimiser())->src($category);

        self::assertCount(1, $this->optimised);
        [, $params] = $this->optimised[0];
        self::assertSame(1600, $params['width']);
        self::assertSame(500, $params['height']);
    }

    public function testTheSrcsetOffersEveryWidthWithItsDescriptor(): void
    {
        $this->requireOptimiser();
        $category = $this->category(7, 'Shoes', 'https://shop.test/media/c.jpg');

        $srcset = $this->makeBanner($this->optimiser())->srcset($category);

        $entries = explode(', ', $srcset);
        self::assertCount(3, $entries);
        self::assertSame(
            ['768w', '1280w', '1600w'],
            array_map(static fn (string $entry): string => substr($entry, strrpos($entry, ' ') + 1), $entries),
            'the descriptor must be the derivative width, or the browser picks the wrong one'
        );
    }

    public function testEverySrcsetEntryIsCropped(): void
    {
        $this->requireOptimiser();
        $category = $this->category(7, 'Shoes', 'https://shop.test/media/c.jpg');

        $this->makeBanner($this->optimiser())->srcset($category);

        self::assertCount(3, $this->optimised);
        foreach ($this->optimised as [, $params]) {
            self::assertSame('cover', $params['fit'], 'a banner strip crops around the focal point');
            self::assertSame('auto', $params['format']);
        }
    }

    public function testTheSrcsetHeightsMatchTheBannerAspect(): void
    {
        $this->requireOptimiser();
        $category = $this->category(7, 'Shoes', 'https://shop.test/media/c.jpg');

        $this->makeBanner($this->optimiser())->srcset($category);

        $pairs = array_map(
            static fn (array $call): array => [$call[1]['width'], $call[1]['height']],
            $this->optimised
        );
        self::assertSame([[768, 240], [1280, 400], [1600, 500]], $pairs);
    }

    public function testTheEntriesAreSeparatedByACommaAndASpace(): void
    {
        $this->requireOptimiser();
        $category = $this->category(7, 'Shoes', 'https://shop.test/media/c.jpg');

        $srcset = $this->makeBanner($this->optimiser())->srcset($category);

        self::assertSame(2, substr_count($srcset, ', '));
        self::assertStringNotContainsString(',,', $srcset);
    }

    public function testWithoutTheImageModuleTheRawCategoryImageIsServed(): void
    {
        $banner = $this->makeBanner(null, new \RuntimeException('not installed'));
        $category = $this->category(7, 'Shoes', 'https://shop.test/media/c.jpg');

        self::assertSame('https://shop.test/media/c.jpg', $banner->src($category));
        self::assertSame(
            'https://shop.test/media/c.jpg 768w, '
            . 'https://shop.test/media/c.jpg 1280w, '
            . 'https://shop.test/media/c.jpg 1600w',
            $banner->srcset($category),
            'the descriptors still differ, so the browser is not misled about the widths'
        );
    }

    public function testAFailingOptimiserFallsBackToTheRawCategoryImage(): void
    {
        $this->requireOptimiser();
        $banner = $this->makeBanner($this->optimiser(new \RuntimeException('convert failed')));
        $category = $this->category(7, 'Shoes', 'https://shop.test/media/c.jpg');

        self::assertSame('https://shop.test/media/c.jpg', $banner->src($category));
    }

    // ------------------------------------------------------------ SwatchData

    /**
     * @param list<array<string, mixed>> $options
     * @return array<string, mixed>
     */
    private function attributes(array $options, string $label = 'Colour'): array
    {
        return ['attributes' => [93 => ['label' => $label, 'options' => $options]]];
    }

    /**
     * The swatch payload for the one attribute the fixtures use. A separate helper because the
     * decoded jsonSwatchConfig is keyed by attribute id, and a literal writes those as ints.
     *
     * @param array<int|string, mixed> $row
     * @return array<int|string, mixed>
     */
    private function swatchesFor(array $row): array
    {
        return ['93' => $row];
    }

    public function testAnAttributeWithNoSwatchConfigRendersAsASelect(): void
    {
        $built = $this->makeSwatchData()->build(
            $this->attributes([['id' => '10', 'label' => 'Red']]),
            []
        );

        self::assertSame('dropdown', $built[93]['inputType']);
        self::assertFalse($built[93]['isSwatch'], 'without swatch data there is nothing visual to render');
    }

    #[DataProvider('inputTypeProvider')]
    public function testOnlyVisualAndTextAttributesRenderAsSwatchButtons(string $inputType, bool $isSwatch): void
    {
        $built = $this->makeSwatchData()->build(
            $this->attributes([['id' => '10', 'label' => 'Red']]),
            $this->swatchesFor(['additional_data' => (string) json_encode(['swatch_input_type' => $inputType])])
        );

        self::assertSame($inputType, $built[93]['inputType']);
        self::assertSame($isSwatch, $built[93]['isSwatch']);
    }

    /** @return array<string, array{string, bool}> */
    public static function inputTypeProvider(): array
    {
        return [
            'visual' => ['visual', true],
            'text' => ['text', true],
            'dropdown' => ['dropdown', false],
            'unknown' => ['something-else', false],
        ];
    }

    public function testUnparseableSwatchMetadataFallsBackToASelect(): void
    {
        $built = $this->makeSwatchData()->build(
            $this->attributes([['id' => '10', 'label' => 'Red']]),
            $this->swatchesFor(['additional_data' => 'not json'])
        );

        self::assertSame('dropdown', $built[93]['inputType'], 'a broken payload must not hide the options');
        self::assertCount(1, $built[93]['options']);
    }

    public function testAColourSwatchCarriesItsHexValue(): void
    {
        $built = $this->makeSwatchData()->build(
            $this->attributes([['id' => '10', 'label' => 'Red']]),
            $this->swatchesFor(['10' => ['type' => '1', 'value' => '#ff0000']])
        );

        self::assertSame('color', $built[93]['options'][0]['swatchType']);
        self::assertSame('#ff0000', $built[93]['options'][0]['swatchValue']);
    }

    public function testAnImageSwatchKeepsTheUrlCoreAlreadyBuilt(): void
    {
        $built = $this->makeSwatchData()->build(
            $this->attributes([['id' => '10', 'label' => 'Red']]),
            $this->swatchesFor(['10' => ['type' => '2', 'value' => '/media/swatch/swatch_image/r/e/red.png']])
        );

        self::assertSame('image', $built[93]['options'][0]['swatchType']);
        self::assertSame(
            '/media/swatch/swatch_image/r/e/red.png',
            $built[93]['options'][0]['swatchValue'],
            'jsonSwatchConfig already holds the URL'
        );
    }

    public function testAnImageSwatchWithNoFileYieldsNoUrlRatherThanABrokenOne(): void
    {
        $built = $this->makeSwatchData()->build(
            $this->attributes([['id' => '10', 'label' => 'Red']]),
            $this->swatchesFor(['10' => ['type' => '2', 'value' => '']])
        );

        self::assertSame('', $built[93]['options'][0]['swatchValue']);
    }

    public function testATextSwatchCarriesItsOwnValue(): void
    {
        $built = $this->makeSwatchData()->build(
            $this->attributes([['id' => '10', 'label' => 'Extra Large']], 'Size'),
            $this->swatchesFor(['10' => ['type' => '0', 'value' => 'XL']])
        );

        self::assertSame('text', $built[93]['options'][0]['swatchType']);
        self::assertSame('XL', $built[93]['options'][0]['swatchValue']);
    }

    public function testATextSwatchWithNoValueFallsBackToTheOptionLabel(): void
    {
        $built = $this->makeSwatchData()->build(
            $this->attributes([['id' => '10', 'label' => 'Extra Large']], 'Size'),
            $this->swatchesFor(['10' => ['type' => '0', 'value' => '']])
        );

        self::assertSame('Extra Large', $built[93]['options'][0]['swatchValue'], 'a blank button is unclickable');
    }

    public function testAnOptionWithNoSwatchRowAtAllStillRendersItsLabel(): void
    {
        $built = $this->makeSwatchData()->build(
            $this->attributes([['id' => '10', 'label' => 'Red'], ['id' => '11', 'label' => 'Blue']]),
            $this->swatchesFor(['10' => ['type' => '1', 'value' => '#ff0000']])
        );

        self::assertSame('text', $built[93]['options'][1]['swatchType']);
        self::assertSame('Blue', $built[93]['options'][1]['swatchValue']);
    }

    public function testAnUnknownSwatchTypeDegradesToText(): void
    {
        $built = $this->makeSwatchData()->build(
            $this->attributes([['id' => '10', 'label' => 'Red']]),
            $this->swatchesFor(['10' => ['type' => '9', 'value' => 'whatever']])
        );

        self::assertSame('text', $built[93]['options'][0]['swatchType']);
    }

    public function testEveryOptionKeepsItsIdAndLabel(): void
    {
        $built = $this->makeSwatchData()->build(
            $this->attributes([['id' => 10, 'label' => 'Red'], ['id' => 11, 'label' => 'Blue']]),
            []
        );

        self::assertSame(
            [['10', 'Red'], ['11', 'Blue']],
            array_map(
                static fn (array $option): array => [$option['id'], $option['label']],
                $built[93]['options']
            ),
            'ids are strings so the template can compare them to the DOM values'
        );
    }

    public function testTheAttributeKeepsItsIdAndLabel(): void
    {
        $built = $this->makeSwatchData()->build($this->attributes([], 'Colour'), []);

        self::assertSame(93, $built[93]['id']);
        self::assertSame('Colour', $built[93]['label']);
    }

    public function testAnAttributeWithNoLabelGetsAnEmptyOne(): void
    {
        $built = $this->makeSwatchData()->build(['attributes' => [93 => ['options' => []]]], []);

        self::assertSame('', $built[93]['label']);
    }

    public function testASimpleProductHasNoSwatches(): void
    {
        self::assertSame([], $this->makeSwatchData()->build([], []));
    }

    public function testEveryConfigurableAttributeIsBuilt(): void
    {
        $built = $this->makeSwatchData()->build(
            [
                'attributes' => [
                    93 => ['label' => 'Colour', 'options' => [['id' => '1', 'label' => 'Red']]],
                    144 => ['label' => 'Size', 'options' => [['id' => '2', 'label' => 'M']]],
                ],
            ],
            []
        );

        self::assertSame([93, 144], array_keys($built));
    }

    public function testNoLowStockLineIsShownWhenTheMerchantHasNotSetAThreshold(): void
    {
        $data = $this->makeSwatchData([5 => 1]);

        self::assertSame([], $data->lowStockMap($this->variants([5])));
    }

    public function testAnUnsetThresholdSkipsTheStockLookupEntirely(): void
    {
        // The guard is not about the answer — with no threshold nothing can ever qualify — it is
        // about not issuing one stock read per variant on every configurable PDP view.
        $this->makeSwatchData([5 => 1, 6 => 2, 7 => 3])->lowStockMap($this->variants([5, 6, 7]));

        self::assertSame(0, $this->stockReads);
    }

    #[DataProvider('disabledThresholdProvider')]
    public function testANonPositiveThresholdDisablesTheLowStockLine(int $threshold): void
    {
        $data = $this->makeSwatchData([5 => 1], $threshold);

        self::assertSame([], $data->lowStockMap($this->variants([5])));
        self::assertSame(0, $this->stockReads, 'a disabled threshold must not cost a stock read');
    }

    /** @return array<string, array{int}> */
    public static function disabledThresholdProvider(): array
    {
        return ['zero' => [0], 'negative' => [-3]];
    }

    public function testAVariantAtTheThresholdIsStillLowStock(): void
    {
        $data = $this->makeSwatchData([5 => 3], 3);

        self::assertSame([5 => 'Only 3 left'], $data->lowStockMap($this->variants([5])));
    }

    public function testAVariantAboveTheThresholdIsNotFlagged(): void
    {
        $data = $this->makeSwatchData([5 => 4], 3);

        self::assertSame([], $data->lowStockMap($this->variants([5])));
    }

    #[DataProvider('unstockedProvider')]
    public function testAVariantWithNothingLeftIsNotFlaggedAsAlmostGone(int $qty): void
    {
        // "Only 0 left" and "Only -2 left" are both worse than saying nothing.
        $data = $this->makeSwatchData([5 => $qty], 3);

        self::assertSame([], $data->lowStockMap($this->variants([5])));
    }

    /** @return array<string, array{int}> */
    public static function unstockedProvider(): array
    {
        return ['out of stock' => [0], 'oversold' => [-2]];
    }

    #[DataProvider('decimalProvider')]
    public function testADecimalCountIsPrintedAsCorePrintsIt(float $qty, string $expected): void
    {
        // Core's stockqty template passes getStockQtyLeft(), a float, to __('Only %1 left'):
        // PHP prints 2.5 as "2.5" and 3.0 as "3". An (int) cast turned 2.5 into 2 and hid 0.5.
        $data = $this->makeSwatchData([5 => $qty], 5);

        self::assertSame([5 => $expected], $data->lowStockMap($this->variants([5])));
    }

    /** @return array<string, array{float, string}> */
    public static function decimalProvider(): array
    {
        return [
            'two and a half' => [2.5, 'Only 2.5 left'],
            'half' => [0.5, 'Only 0.5 left'],
            'whole' => [3.0, 'Only 3 left'],
        ];
    }

    public function testAnUnmanagedVariantGetsNoLine(): void
    {
        $data = $this->makeSwatchData([5 => null], 5);

        self::assertSame([], $data->lowStockMap($this->variants([5])));
    }

    public function testOnlyTheLowVariantsAreFlagged(): void
    {
        $data = $this->makeSwatchData([5 => 1, 6 => 50, 7 => 2], 3);

        self::assertSame(
            [5 => 'Only 1 left', 7 => 'Only 2 left'],
            $data->lowStockMap($this->variants([5, 6, 7]))
        );
    }

    public function testTheMapIsKeyedBySimpleProductIdSoThePdpCanLookItUp(): void
    {
        $data = $this->makeSwatchData([42 => 2], 5);

        self::assertSame([42], array_keys($data->lowStockMap($this->variants([42]))));
    }

    public function testAConfigurableWithNoVariantsYieldsNoMessages(): void
    {
        self::assertSame([], $this->makeSwatchData([], 5)->lowStockMap([]));
    }

    public function testTheThresholdIsReadAtStoreScope(): void
    {
        $this->makeSwatchData([], 5)->lowStockMap([]);

        self::assertSame('store', $this->scopes['cataloginventory/options/stock_threshold_qty']);
    }
}
