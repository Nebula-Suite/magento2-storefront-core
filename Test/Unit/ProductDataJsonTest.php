<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Helper\Image as ImageHelper;
use Magento\Catalog\Model\Product;
use Magento\Framework\DataObject;
use Magento\Framework\Locale\FormatInterface;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\Price\PriceInterface;
use Magento\Framework\Pricing\PriceInfoInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\QtyLeft;
use Nebula\NftCore\ViewModel\BundleData;
use Nebula\NftCore\ViewModel\DownloadableData;
use Nebula\NftCore\ViewModel\GalleryData;
use Nebula\NftCore\ViewModel\ProductImage;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;

/**
 * The three view models that hand a product to an Alpine component as JSON.
 *
 * What binds them is the boundary: each takes something Magento produced for a different consumer
 * — a bundle block's price jsonConfig, a links block's jsonConfig, a media gallery collection —
 * and reshapes it into the payload a component reads. Nothing downstream can correct a mistake
 * made here, because the template only emits the encoding and the component only reads it.
 *
 * Two failure modes are worth a test each, and neither is visible on a happy-path page:
 *
 * **The empty map that encodes as an array.** `(object) []` is `{}` in JSON and `[]` is `[]`, and
 * a component doing `data.selections[id]` gets a different answer from each. The casts in these
 * three classes are the only thing holding that, so the assertions below encode and compare the
 * string rather than the PHP value.
 *
 * **The missing key.** All three read config that other modules produce, with `??` defaults
 * throughout. A bundle selection with no price is 0 and not a fatal; a gallery image with no
 * label falls back to the product name; a video URL in a form the pattern does not know is passed
 * through unchanged rather than turned into a broken iframe src. Those defaults ARE the contract,
 * so they are asserted, not the shape they would have if every key were present.
 */
final class ProductDataJsonTest extends TestCase
{
    // ── BundleData ───────────────────────────────────────────────────────────────────────────

    public function testBundleFlattensEveryOptionsSelectionsIntoOneMapKeyedBySelectionId(): void
    {
        $built = $this->bundleData()->build([
            'isFixedPrice' => true,
            'prices' => ['basePrice' => ['amount' => 40.0]],
            'priceFormat' => ['pattern' => '$%s', 'precision' => 2],
            'options' => [
                ['selections' => [
                    11 => ['prices' => ['finalPrice' => ['amount' => 5.5]], 'qty' => 2, 'customQty' => 1],
                ]],
                ['selections' => [
                    22 => ['prices' => ['finalPrice' => ['amount' => 0.0]], 'qty' => 1, 'customQty' => 0],
                ]],
            ],
        ]);

        $this->assertTrue($built->isFixedPrice);
        $this->assertSame(40.0, $built->basePrice);
        $this->assertSame('$%s', $built->currencyFormat);

        // Asserted through json_encode rather than on the PHP value, because PHP puts a numeric
        // string key back to an integer the moment the object is cast to an array again — the
        // `(string)` in the view model survives only as far as the encoding, which is where it is
        // needed. A component looks up `selections[selectionId]` with the id it read from the DOM.
        $this->assertStringContainsString('"selections":{"11":', json_encode($built) ?: '');
        $this->assertStringContainsString('"22":', json_encode($built) ?: '');
        $this->assertSame(
            ['price' => 5.5, 'defaultQty' => 2.0, 'canChangeQty' => true, 'name' => ''],
            $built->selections->{'11'}
        );
        $this->assertFalse($built->selections->{'22'}['canChangeQty']);
    }

    public function testBundleDefaultsEveryAbsentKeyRatherThanFailing(): void
    {
        // The shape a dynamic-price bundle with a bare selection produces: no basePrice node, no
        // finalPrice, no qty, no customQty. Every one of these has a default in the view model,
        // and the reason is that this config is built by Magento's bundle block, not by us.
        $built = $this->bundleData()->build([
            'options' => [['selections' => [7 => []]]],
        ]);

        $this->assertFalse($built->isFixedPrice);
        $this->assertSame(0.0, $built->basePrice);
        $this->assertSame('%s', $built->currencyFormat, 'no price format means no pattern to read');
        $this->assertSame(
            ['price' => 0.0, 'defaultQty' => 1.0, 'canChangeQty' => false, 'name' => ''],
            $built->selections->{'7'},
            'a selection with no data is one of quantity one, priced at nothing, fixed'
        );
    }

    public function testBundleEncodesItsTwoMapsAsObjectsWhenEmpty(): void
    {
        // The whole point of the `(object)` casts. A bundle with no options at all is not a page
        // that should break: the component reads `{}` and finds nothing, rather than reading `[]`
        // and finding a different type than it was written against.
        $built = $this->bundleData()->build([]);

        $this->assertSame(
            '{"isFixedPrice":false,"basePrice":0,"priceFormat":{},"currencyFormat":"%s","selections":{},'
            . '"i18n":{"oneLeft":"1 required choice left","manyLeft":"%1 required choices left","included":"Included","complete":"All required choices made","madeOf":"%1 of %2 required choices made","change":"Change","add":"Add","choose":"Choose"}}',
            json_encode($built)
        );
    }

    // ── DownloadableData ─────────────────────────────────────────────────────────────────────

    public function testDownloadableSumsNothingAndReportsTheBasePriceAndTheLinkPricesSeparately(): void
    {
        // The running total is the component's job; this view model's contract is that the two
        // halves it needs arrive in the same units. Both are tax-adjusted amounts, which is why
        // the base is read through the price info rather than off the product row.
        $built = $this->downloadable(['pattern' => '€%s'])->build(
            $this->productWithFinalPrice(19.99),
            ['links' => [3 => ['finalPrice' => 4.5], 4 => ['finalPrice' => 0]]]
        );

        $this->assertSame(19.99, $built->basePrice);
        $this->assertSame(['3' => 4.5, '4' => 0.0], (array) $built->links);
        $this->assertSame('€%s', $built->currencyFormat);
        $this->assertSame(['pattern' => '€%s'], $built->priceFormat);
        $this->assertSame(['chooseLink' => 'Choose at least one link'], $built->i18n);
    }

    public function testDownloadableTreatsALinkWithNoPriceAsFreeRatherThanAsAbsent(): void
    {
        $built = $this->downloadable([])->build(
            $this->productWithFinalPrice(0.0),
            ['links' => [9 => []]]
        );

        $this->assertSame(['9' => 0.0], (array) $built->links);
        $this->assertSame('%s', $built->currencyFormat, 'a price format with no pattern still formats');
    }

    public function testDownloadableEncodesItsLinkMapAsAnObjectWhenTheProductHasNoSeparateLinks(): void
    {
        $built = $this->downloadable([])->build($this->productWithFinalPrice(12.0), []);

        // `links` is cast and encodes as `{}`; `priceFormat` is not, and encodes as `[]` — where
        // BundleData, whose payload is otherwise the same shape, emits `{}` for it. Recorded here
        // rather than corrected: the divergence is only reachable with a locale format that is
        // empty, which FormatInterface does not produce in a working store, and both encodings
        // answer `undefined` to the only thing the component asks them (`priceFormat.precision`).
        // If that ever stops being true, this assertion is where it will be noticed.
        $this->assertSame('{"basePrice":12,"priceFormat":[],"currencyFormat":"%s","links":{},"i18n":{"chooseLink":"Choose at least one link"}}', json_encode($built));
    }

    // ── GalleryData ──────────────────────────────────────────────────────────────────────────

    public function testGalleryIsEmptyWhenTheProductHasNoMediaGalleryAtAll(): void
    {
        // getMediaGalleryImages() returns null on a product loaded without its media, which is not
        // an error state — it is a PDP with no pictures, and the component is given nothing.
        $product = $this->createStub(Product::class);
        $product->method('getMediaGalleryImages')->willReturn(null);

        $this->assertSame([], (new GalleryData($this->imageHelper()))->forProduct($product));
    }

    public function testGalleryGivesEachImageThreeSizesAndPrefersTheOriginalForTheLightbox(): void
    {
        $images = (new GalleryData($this->imageHelper()))->forProduct($this->productWithGallery([
            new DataObject([
                'file' => '/a/photo.jpg',
                'url' => 'https://cdn.test/media/a/photo.jpg',
                'label' => 'The front',
            ]),
        ]));

        $this->assertCount(1, $images);
        $this->assertSame('https://cdn.test/product_page_image_medium//a/photo.jpg', $images[0]['main']);
        $this->assertSame('https://cdn.test/product_page_image_small//a/photo.jpg', $images[0]['thumb']);
        $this->assertSame(
            'https://cdn.test/media/a/photo.jpg',
            $images[0]['full'],
            'the lightbox gets the un-resized source, so a zoom shows detail and no image is generated'
        );
        $this->assertSame('The front', $images[0]['caption']);
        $this->assertSame('image', $images[0]['media_type']);
        $this->assertArrayNotHasKey('video_url', $images[0], 'an image carries no video keys');
        $this->assertArrayNotHasKey('provider', $images[0]);
    }

    public function testGalleryFallsBackToTheMediumUrlAndTheProductNameWhenTheEntryIsBare(): void
    {
        $images = (new GalleryData($this->imageHelper()))->forProduct(
            $this->productWithGallery([new DataObject(['file' => '/b/plain.jpg'])], 'Blue Hoodie')
        );

        $this->assertSame($images[0]['main'], $images[0]['full'], 'no original URL, so the frame image serves the lightbox');
        $this->assertSame('Blue Hoodie', $images[0]['caption'], 'an unlabelled image is captioned with the product');
        $this->assertSame('image', $images[0]['media_type'], 'no media_type means an image');
    }

    public function testGalleryMarksImagesLabelledAsSpinFramesAndDropsThePrefixFromTheCaption(): void
    {
        $images = (new GalleryData($this->imageHelper()))->forProduct($this->productWithGallery(
            [
                new DataObject(['file' => '/s/front.jpg', 'label' => 'Front']),
                new DataObject(['file' => '/s/f01.jpg', 'label' => '360: Turntable']),
                new DataObject(['file' => '/s/f02.jpg', 'label' => '360:']),
            ],
            'Chair'
        ));

        $this->assertArrayNotHasKey('spin', $images[0], 'an ordinary image is not a spin frame');
        $this->assertTrue($images[1]['spin']);
        $this->assertSame('Turntable', $images[1]['caption']);
        $this->assertTrue($images[2]['spin']);
        $this->assertSame('Chair', $images[2]['caption'], 'a bare prefix falls back to the product name');
    }

    public function testGalleryReadsAFocalPointFromTheLabelAndDropsTheTokenFromTheCaption(): void
    {
        $images = (new GalleryData($this->imageHelper()))->forProduct($this->productWithGallery(
            [
                new DataObject(['file' => '/f/plain.jpg', 'label' => 'Front']),
                new DataObject(['file' => '/f/top.jpg', 'label' => 'focus:50,20 Top']),
                new DataObject(['file' => '/f/spaced.jpg', 'label' => 'focus: 12.5 , 100']),
                new DataObject(['file' => '/f/spin.jpg', 'label' => '360: focus:0,0 Turn']),
                new DataObject(['file' => '/f/out.jpg', 'label' => 'focus:150,20 Out']),
                new DataObject(['file' => '/f/neg.jpg', 'label' => 'focus:-5,20 Neg']),
                new DataObject(['file' => '/f/bad.jpg', 'label' => 'focus:top Bad']),
                new DataObject(['file' => '/f/later.jpg', 'label' => 'Side focus:10,10']),
            ],
            'Lamp'
        ));

        $this->assertArrayNotHasKey('focus', $images[0], 'no token, no focal point: the image stays centred');
        $this->assertSame(['50% 20%', 'Top'], [$images[1]['focus'], $images[1]['caption']]);
        $this->assertSame(['12.5% 100%', 'Lamp'], [$images[2]['focus'], $images[2]['caption']]);
        $this->assertSame(['0% 0%', 'Turn', true], [$images[3]['focus'], $images[3]['caption'], $images[3]['spin']]);
        foreach ([4 => 'Out', 5 => 'Neg', 6 => 'Bad'] as $i => $caption) {
            $this->assertArrayNotHasKey('focus', $images[$i], $caption . ': an invalid focal point is ignored');
            $this->assertSame($caption, $images[$i]['caption'], $caption . ': the token still leaves the caption');
        }
        $this->assertArrayNotHasKey('focus', $images[7], 'the token only counts at the start of the label');
        $this->assertSame('Side focus:10,10', $images[7]['caption']);
    }

    public function testUnframedGalleryServesTheShowcaseSizes(): void
    {
        $gallery = [new DataObject(['file' => '/u/wide.jpg'])];
        $framed = (new GalleryData($this->imageHelper()))->forProduct($this->productWithGallery($gallery, 'P'));
        $unframed = (new GalleryData($this->imageHelper()))->forProduct($this->productWithGallery($gallery, 'P'), true);

        $this->assertSame('https://cdn.test/product_page_image_medium//u/wide.jpg', $framed[0]['main']);
        $this->assertSame('https://cdn.test/product_page_image_showcase//u/wide.jpg', $unframed[0]['main']);
        $this->assertSame('https://cdn.test/product_page_image_showcase_large//u/wide.jpg', $unframed[0]['large']);
        $this->assertSame([700, 700, 1400], [$unframed[0]['width'], $unframed[0]['height'], $unframed[0]['large_width']]);
        $this->assertSame($framed[0]['thumb'], $unframed[0]['thumb'], 'thumbs stay square in every layout');
    }

    public function testShowcaseMovesSpinFramesAndVideosOffTheStage(): void
    {
        $photo = ['main' => 'p', 'media_type' => 'image'];
        $frame = ['main' => 's1', 'media_type' => 'image', 'spin' => true];
        $frame2 = ['main' => 's2', 'media_type' => 'image', 'spin' => true];
        $video = ['main' => 'v', 'media_type' => 'external-video'];
        $data = new GalleryData($this->imageHelper());

        $this->assertSame(
            ['photos' => [$photo], 'spin' => [$frame, $frame2], 'videos' => [$video]],
            $data->showcaseSets([$frame, $photo, $frame2, $video])
        );
        $this->assertSame(
            ['photos' => [$frame, $frame2, $video], 'spin' => [], 'videos' => []],
            $data->showcaseSets([$frame, $frame2, $video]),
            'without a photo the stage keeps everything, so it never starts empty'
        );
    }

    public function testShowcaseKeepsALoneSpinFrameAmongThePhotos(): void
    {
        $photo = ['main' => 'p', 'media_type' => 'image'];
        $frame = ['main' => 's', 'media_type' => 'image', 'spin' => true];
        $images = [$photo, $frame];

        $this->assertSame(
            ['photos' => $images, 'spin' => [], 'videos' => []],
            (new GalleryData($this->imageHelper()))->showcaseSets($images),
            'one frame cannot turn, so it stays a photo in its own place'
        );
    }

    public function testGalleryPutsTheMainRoleImageFirstSoItIsTheOneRenderedAsTheLcpImage(): void
    {
        $images = (new GalleryData($this->imageHelper()))->forProduct($this->productWithGallery(
            [
                new DataObject(['file' => '/a/side.jpg']),
                new DataObject(['file' => '/a/back.jpg']),
                new DataObject(['file' => '/a/front.jpg']),
            ],
            'A Product',
            '/a/front.jpg'
        ));

        $this->assertSame(
            ['/a/front.jpg', '/a/side.jpg', '/a/back.jpg'],
            array_map(static fn (array $i) => substr($i['main'], strlen('https://cdn.test/product_page_image_medium/')), $images),
            'the main role moves to the front and the rest keep their admin order'
        );
    }

    public function testGalleryKeepsAdminOrderWhenTheMainRoleIsUnsetOrNotInTheGallery(): void
    {
        $gallery = [new DataObject(['file' => '/a/one.jpg']), new DataObject(['file' => '/a/two.jpg'])];

        foreach ([null, 'no_selection', '/a/elsewhere.jpg'] as $mainRole) {
            $images = (new GalleryData($this->imageHelper()))->forProduct($this->productWithGallery($gallery, 'P', $mainRole));
            $this->assertStringEndsWith('/a/one.jpg', $images[0]['main'], var_export($mainRole, true));
        }
    }

    public function testGalleryCarriesTheLargeSrcsetCandidateAndTheServedSizes(): void
    {
        $images = (new GalleryData($this->imageHelper()))->forProduct($this->productWithGallery([
            new DataObject(['file' => '/a/photo.jpg']),
        ]));

        $this->assertSame('https://cdn.test/product_page_image_large//a/photo.jpg', $images[0]['large']);
        $this->assertSame(
            'https://cdn.test/product_page_image_compact//a/photo.jpg 400w, '
            . 'https://cdn.test/product_page_image_mid//a/photo.jpg 800w, '
            . 'https://cdn.test/product_page_image_large//a/photo.jpg 1400w',
            $images[0]['srcset']
        );
        $this->assertSame(
            [700, 700, 1400, 90, 90],
            [$images[0]['width'], $images[0]['height'], $images[0]['large_width'], $images[0]['thumb_width'], $images[0]['thumb_height']],
            'width/height come from each role\'s view.xml size, so the frame and thumbs reserve their box'
        );
    }

    #[DataProvider('videoUrls')]
    public function testGalleryNormalisesAWatchUrlToItsEmbeddableForm(
        string $watchUrl,
        string $expectedEmbed,
        string $expectedProvider
    ): void {
        $images = (new GalleryData($this->imageHelper()))->forProduct($this->productWithGallery([
            new DataObject([
                'file' => '/c/still.jpg',
                'media_type' => 'external-video',
                'video_url' => $watchUrl,
            ]),
        ]));

        $this->assertSame('external-video', $images[0]['media_type']);
        $this->assertSame($expectedEmbed, $images[0]['video_url']);
        $this->assertSame($expectedProvider, $images[0]['provider']);
    }

    /**
     * The iframe title is what a screen reader announces for the player, so two videos on one
     * product must not share it. ProductVideo's own title wins; the caption is the fallback.
     */
    public function testGalleryGivesEachVideoItsOwnTitleAndFallsBackToTheCaption(): void
    {
        $images = (new GalleryData($this->imageHelper()))->forProduct($this->productWithGallery([
            new DataObject([
                'file' => '/c/one.jpg',
                'media_type' => 'external-video',
                'video_url' => 'https://youtu.be/aaaaaaaaaaa',
                'video_title' => 'How to pack it',
                'label' => 'Packing',
            ]),
            new DataObject([
                'file' => '/c/two.jpg',
                'media_type' => 'external-video',
                'video_url' => 'https://vimeo.com/76979871',
                'label' => 'On the trail',
            ]),
            new DataObject(['file' => '/c/still.jpg', 'label' => 'Still']),
        ], 'Strive Pack'));

        $this->assertSame('How to pack it', $images[0]['video_title']);
        $this->assertSame('On the trail', $images[1]['video_title']);
        $this->assertArrayNotHasKey('video_title', $images[2], 'an image carries no video keys');
    }

    /**
     * @return array<string, array{0:string, 1:string, 2:string}>
     */
    public static function videoUrls(): array
    {
        return [
            'youtube watch' => [
                'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
                'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
                'youtube',
            ],
            'youtu.be short' => [
                'https://youtu.be/dQw4w9WgXcQ',
                'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ',
                'youtube',
            ],
            'vimeo' => [
                'https://vimeo.com/76979871',
                'https://player.vimeo.com/video/76979871',
                'vimeo',
            ],
            'vimeo with the /video/ segment' => [
                'https://vimeo.com/video/76979871',
                'https://player.vimeo.com/video/76979871',
                'vimeo',
            ],
            // Passed through rather than mangled. An admin can paste any URL into the video field,
            // and a host this pattern does not know is likelier to be embeddable as given than to
            // be improved by guessing at it.
            'a host neither pattern matches' => [
                'https://videos.example.test/embed/9',
                'https://videos.example.test/embed/9',
                'youtube',
            ],
            'no URL at all' => ['', '', 'youtube'],
        ];
    }

    // ── Doubles ──────────────────────────────────────────────────────────────────────────────

    private function bundleData(): BundleData
    {
        return new BundleData(
            $this->createStub(ProductImage::class),
            $this->createStub(StockRegistryInterface::class),
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(PriceCurrencyInterface::class),
            $this->createStub(QtyLeft::class)
        );
    }

    /**
     * @param array<string, mixed> $priceFormat
     */
    private function downloadable(array $priceFormat): DownloadableData
    {
        $format = $this->createStub(FormatInterface::class);
        $format->method('getPriceFormat')->willReturn($priceFormat);

        return new DownloadableData($format, $this->createStub(BundleData::class));
    }

    private function productWithFinalPrice(float $value): Product
    {
        $amount = $this->createStub(AmountInterface::class);
        $amount->method('getValue')->willReturn($value);

        $price = $this->createStub(PriceInterface::class);
        $price->method('getAmount')->willReturn($amount);

        $priceInfo = $this->createStub(PriceInfoInterface::class);
        $priceInfo->method('getPrice')->willReturn($price);

        $product = $this->createStub(Product::class);
        $product->method('getPriceInfo')->willReturn($priceInfo);

        return $product;
    }

    /**
     * @param array<int, DataObject> $images
     */
    private function productWithGallery(array $images, string $name = 'A Product', ?string $mainRole = null): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getMediaGalleryImages')->willReturn($images);
        $product->method('getName')->willReturn($name);
        $product->method('getData')->willReturnCallback(static fn ($key = '') => $key === 'image' ? $mainRole : null);

        return $product;
    }

    /**
     * The image helper is a fluent builder — `init()` and `setImageFile()` both return it — so the
     * double answers with itself and reports back what it was asked for. That is what makes the
     * assertions above able to say WHICH role produced which URL, which is the only interesting
     * thing about this call: `main` and `thumb` come from the same three lines with one argument
     * different, and swapping them renders a thumbnail into the frame.
     */
    private function imageHelper(): ImageHelper
    {
        $helper = $this->createStub(ImageHelper::class);
        $role = '';
        $file = '';

        $helper->method('init')->willReturnCallback(
            function ($product, $imageId) use ($helper, &$role, &$file) {
                $role = (string) $imageId;
                $file = '';

                return $helper;
            }
        );
        $helper->method('setImageFile')->willReturnCallback(
            function ($given) use ($helper, &$file) {
                $file = (string) $given;

                return $helper;
            }
        );
        $helper->method('getUrl')->willReturnCallback(
            static function () use (&$role, &$file): string {
                return 'https://cdn.test/' . $role . '/' . $file;
            }
        );
        $sizes = [
            'product_page_image_small' => 90,
            'product_page_image_medium' => 700,
            'product_page_image_large' => 1400,
            'product_page_image_compact' => 400,
            'product_page_image_mid' => 800,
            'product_page_image_showcase' => 700,
            'product_page_image_showcase_large' => 1400,
        ];
        // By reference: an arrow function would freeze $role at '' when the double is built.
        $size = static function () use ($sizes, &$role): ?int {
            return $sizes[$role] ?? null;
        };
        $helper->method('getWidth')->willReturnCallback($size);
        $helper->method('getHeight')->willReturnCallback($size);

        return $helper;
    }
}
