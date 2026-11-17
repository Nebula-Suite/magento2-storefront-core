<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category\Collection as CategoryCollection;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\ResourceModel\Country\Collection as CountryCollection;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountryCollectionFactory;
use Magento\Framework\DB\Select;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Rate;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\NftCore\ViewModel\Navigation;
use Nebula\NftCore\ViewModel\ShippingEstimator;

require_once __DIR__ . '/_files/generated-code.php';

/**
 * The two view models that assemble a page region out of something Magento loaded.
 *
 * `Navigation` turns a flat category collection into the nested menu; `ShippingEstimator` turns a
 * quote's address into the cart's estimate form and its rates. What binds them is that both are
 * one query away from an expensive mistake, and neither mistake looks like an error:
 *
 * - **Navigation's level filter is `rootLevel + depth + 1`.** Off by one in either direction and
 *   the menu silently loses its last level or loads the whole catalog into a header. The tree
 *   assembly relies on parents arriving before children, which is the collection's `level ASC`
 *   order and not an invariant of the data — so the order and the filter are asserted, not just
 *   the shape that comes out.
 * - **ShippingEstimator collects rates only when there are none.** Its own comment says why:
 *   forcing a collect on a quote that already has rates recomputes on top of the loaded totals
 *   and doubles a per-item flat rate. A test that only checked the returned rows would pass
 *   either way, so what is asserted is whether the collect happened.
 *
 * Both also have a degradation worth pinning. A menu that cannot build logs and renders nothing,
 * because a header is not worth a 500; an estimator with no destination yet returns no rates
 * rather than asking for them.
 */
final class PageRegionBuildersTest extends TestCase
{
    // ── Navigation ───────────────────────────────────────────────────────────────────────────

    public function testTheMenuNestsChildrenUnderTheirParentAndFlagsWhoHasThem(): void
    {
        // The menu label and text are Pro: Free leaves both stored values unread.
        $tree = $this->navigationOver([
            $this->category(id: 3, parent: 2, name: 'Women', url: 'https://shop.test/women', headerText: ' New season '),
            $this->category(id: 4, parent: 2, name: 'Men', url: 'https://shop.test/men', label: ' Him '),
            $this->category(id: 10, parent: 3, name: 'Tops', url: 'https://shop.test/women/tops'),
        ])->getMenuTree();

        $this->assertSame(
            [
                [
                    'id' => 3,
                    'nebulaId' => '',
                    'name' => 'Women',
                    'type' => 'category',
                    'label' => 'Women',
                    'url' => 'https://shop.test/women',
                    'openInNew' => false,
                    'cssClass' => '',
                    'html' => '',
                    'image' => '',
                    'layout' => '',
                    'badge' => '',
                    'headerText' => '',
                    'children' => [[
                        'id' => 10,
                        'nebulaId' => '',
                        'name' => 'Tops',
                        'type' => 'category',
                        'label' => 'Tops',
                        'url' => 'https://shop.test/women/tops',
                        'openInNew' => false,
                        'cssClass' => '',
                        'html' => '',
                        'image' => '',
                        'layout' => '',
                        'badge' => '',
                        'headerText' => '',
                        'children' => [],
                        'hasChildren' => false,
                    ]],
                    'hasChildren' => true,
                ],
                [
                    'id' => 4,
                    'nebulaId' => '',
                    'name' => 'Men',
                    'type' => 'category',
                    'label' => 'Men',
                    'url' => 'https://shop.test/men',
                    'openInNew' => false,
                    'cssClass' => '',
                    'html' => '',
                    'image' => '',
                    'layout' => '',
                    'badge' => '',
                    'headerText' => '',
                    'children' => [],
                    'hasChildren' => false,
                ],
            ],
            $tree,
            'collection order is menu order: level first for the build, position for the siblings'
        );
    }

    public function testACategoryWhoseParentIsNotInTheCollectionIsLeftOutRatherThanFloatedToTheTop(): void
    {
        // The filters can return a child without its parent — the parent may be disabled or
        // excluded from the menu. Attaching such a node to the root would put a third-level
        // category in the top bar, which reads as a broken menu rather than as a hidden parent.
        $tree = $this->navigationOver([
            $this->category(id: 3, parent: 2, name: 'Women', url: '/women'),
            $this->category(id: 77, parent: 66, name: 'Orphan', url: '/orphan'),
        ])->getMenuTree();

        $this->assertCount(1, $tree);
        $this->assertSame('Women', $tree[0]['name']);
    }

    public function testTheLevelFilterReachesExactlyOneLevelBelowWhatWasAsked(): void
    {
        // rootLevel 1, depth 2 → levels up to 4: the top level (2), its children (3) and their
        // children (4). One less and a megamenu loses its grandchildren; one more and the header
        // query walks a level of the catalog nothing renders.
        $filters = [];
        $this->navigationOver([], rootLevel: 1, filterLog: $filters)->getMenuTree(2);

        $this->assertContains(['level', ['lteq' => 4]], $filters);
    }

    public function testDepthIsClampedToOneSoATemplateCannotAskForNoMenuAtAll(): void
    {
        $filters = [];
        $this->navigationOver([], rootLevel: 1, filterLog: $filters)->getMenuTree(0);

        $this->assertContains(['level', ['lteq' => 3]], $filters, 'depth 0 is read as the default depth of 1');
    }

    public function testTheTreeIsBuiltOncePerDepthAndNotOncePerCallSite(): void
    {
        // Header, mobile drawer and footer all ask the same view model in one request. Without
        // the per-depth cache that is three category collections per page.
        $navigation = $this->navigationOver([$this->category(id: 3, parent: 2, name: 'Women', url: '/w')], builds: $builds);

        $navigation->getMenuTree();
        $navigation->getMenuTree();
        $navigation->getMenuTree(2);

        $this->assertSame(2, $builds->count, 'twice at depth 1 is one build; a different depth is a different tree');
    }

    public function testAMenuThatCannotBeBuiltIsLoggedAndRenderedAsNothing(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('error')
            ->with($this->stringContains('NFT navigation tree build failed'));

        $repository = $this->createStub(CategoryRepositoryInterface::class);
        $repository->method('get')->willThrowException(new \RuntimeException('root category is gone'));

        $navigation = new Navigation(
            $this->storeManager(),
            $this->createStub(CollectionFactory::class),
            $repository,
            $logger
        );

        $this->assertSame([], $navigation->getMenuTree(), 'a header is not worth a 500');
    }

    // ── ShippingEstimator ────────────────────────────────────────────────────────────────────

    public function testAVirtualQuoteHasNothingToEstimate(): void
    {
        $estimator = $this->estimator();

        $virtual = $this->createStub(Quote::class);
        $virtual->method('isVirtual')->willReturn(true);

        $physical = $this->createStub(Quote::class);
        $physical->method('isVirtual')->willReturn(false);

        $this->assertFalse($estimator->isApplicable($virtual));
        $this->assertTrue($estimator->isApplicable($physical));
    }

    public function testTheCountrySelectIsTheStoresAllowedListWithoutAnEmptyFirstOption(): void
    {
        // toOptionArray(false) — the argument is the empty "please select" row, and the template
        // renders its own placeholder. Passing true would produce two.
        $collection = $this->createMock(CountryCollection::class);
        $collection->method('loadByStore')->willReturnSelf();
        $collection->expects($this->once())
            ->method('toOptionArray')
            ->with(false)
            ->willReturn([['value' => 'NL', 'label' => 'Netherlands']]);

        $factory = $this->createStub(CountryCollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $this->assertSame(
            [['value' => 'NL', 'label' => 'Netherlands']],
            (new ShippingEstimator($factory, $this->createStub(DirectoryHelper::class)))->getCountryOptions()
        );
    }

    public function testASavedDestinationIsPreselectedOverTheStoreDefault(): void
    {
        $address = $this->createStub(Address::class);
        $address->method('getCountryId')->willReturn('NL');

        $helper = $this->createMock(DirectoryHelper::class);
        $helper->expects($this->never())->method('getDefaultCountry');

        $this->assertSame('NL', $this->estimator($helper)->getCountryId($this->quoteWith($address)));
    }

    public function testAFreshQuotePreselectsTheStoreDefaultCountry(): void
    {
        // Without it no option carries `selected`, so the browser shows the first allowed country
        // (Afghanistan) while checkout, on the same quote, shows the store default (#403).
        $address = $this->createStub(Address::class);
        $address->method('getCountryId')->willReturn(null);

        $store = $this->createStub(Store::class);
        $quote = $this->createStub(Quote::class);
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->method('getStore')->willReturn($store);

        $helper = $this->createMock(DirectoryHelper::class);
        $helper->expects($this->once())->method('getDefaultCountry')->with($store)->willReturn('US');

        $this->assertSame('US', $this->estimator($helper)->getCountryId($quote));
    }

    public function testNoDestinationMeansNoRatesAndNoRateRequest(): void
    {
        $address = $this->createMock(Address::class);
        $address->method('getCountryId')->willReturn(null);
        $address->expects($this->never())->method('collectShippingRates');

        $this->assertSame([], $this->estimator()->getRates($this->quoteWith($address)));
    }

    public function testRatesAlreadyOnTheQuoteAreFlattenedAndNotRecollected(): void
    {
        // The expensive half of this class. The quote's totals collection has already priced this
        // destination; collecting again recomputes on top of it and doubles a per-item flat rate,
        // which shows up as a plausible number rather than as an error.
        $address = $this->createMock(Address::class);
        $address->method('getCountryId')->willReturn('NL');
        $address->method('getGroupedAllShippingRates')->willReturn([
            'flatrate' => [$this->rate('flatrate_flatrate', 'Flat Rate', 'Fixed', 5.0)],
            'freeshipping' => [$this->rate('freeshipping_freeshipping', 'Free Shipping', 'Free', 0.0, 'Not available')],
        ]);
        $address->expects($this->never())->method('collectShippingRates');
        $address->expects($this->never())->method('__call');

        $this->assertSame(
            [
                ['code' => 'flatrate_flatrate', 'carrier' => 'Flat Rate', 'method' => 'Fixed', 'price' => 5.0, 'error' => ''],
                [
                    'code' => 'freeshipping_freeshipping',
                    'carrier' => 'Free Shipping',
                    'method' => 'Free',
                    'price' => 0.0,
                    'error' => 'Not available',
                ],
            ],
            $this->estimator()->getRates($this->quoteWith($address)),
            'a rate that failed keeps its message rather than being dropped — the shopper needs to know why'
        );
    }

    public function testRatesAreCollectedOnceWhenTheQuoteHasNoneYet(): void
    {
        // The case straight after an estimatePost: a destination was just saved and nothing has
        // priced it. Exactly one collect, and the result is read again afterwards.
        // `setCollectShippingRates()` is DataObject magic rather than a declared method, so it
        // arrives through __call — which a mock replaces along with everything else. Recording it
        // there is the only way to see the call at all.
        $magic = [];
        $address = $this->createMock(Address::class);
        $address->method('getCountryId')->willReturn('NL');
        $address->method('__call')->willReturnCallback(
            static function (string $method) use (&$magic, &$address) {
                $magic[] = $method;

                return $address;
            }
        );
        $address->expects($this->once())->method('collectShippingRates')->willReturnSelf();
        $address->method('getGroupedAllShippingRates')->willReturnOnConsecutiveCalls(
            [],
            ['flatrate' => [$this->rate('flatrate_flatrate', 'Flat Rate', 'Fixed', 7.5)]]
        );

        $rates = $this->estimator()->getRates($this->quoteWith($address));

        $this->assertSame([['code' => 'flatrate_flatrate', 'carrier' => 'Flat Rate', 'method' => 'Fixed', 'price' => 7.5, 'error' => '']], $rates);
        $this->assertSame(['setCollectShippingRates'], $magic, 'the collect is armed exactly once');
    }

    public function testTheSavedEstimateIsReadBackSoTheFormRendersWhatWasSubmitted(): void
    {
        $address = $this->createStub(Address::class);
        $address->method('getCountryId')->willReturn('NL');
        $address->method('getPostcode')->willReturn('1011AB');
        $address->method('getRegion')->willReturn('Noord-Holland');
        $address->method('getShippingMethod')->willReturn('flatrate_flatrate');

        $quote = $this->quoteWith($address);
        $estimator = $this->estimator();

        $this->assertSame('NL', $estimator->getCountryId($quote));
        $this->assertSame('1011AB', $estimator->getPostcode($quote));
        $this->assertSame('Noord-Holland', $estimator->getRegion($quote));
        $this->assertSame('flatrate_flatrate', $estimator->getSelectedMethod($quote));
    }

    public function testAnEmptyEstimateIsReadBackAsEmptyStringsRatherThanNulls(): void
    {
        // These are printed straight into value="" attributes; a null would be fine there but a
        // template comparing them to '' would not see it, and the select would lose its selection.
        $address = $this->createStub(Address::class);
        $address->method('getCountryId')->willReturn(null);
        $address->method('getPostcode')->willReturn(null);

        $quote = $this->quoteWith($address);

        $this->assertSame('', $this->estimator()->getCountryId($quote));
        $this->assertSame('', $this->estimator()->getPostcode($quote));
    }

    // ── Doubles ──────────────────────────────────────────────────────────────────────────────

    /**
     * @param array<int, Category> $categories
     * @param array<int, array{0:string, 1:mixed}> $filterLog every addAttributeToFilter call
     */
    private function navigationOver(
        array $categories,
        int $rootLevel = 1,
        array &$filterLog = [],
        ?object &$builds = null
    ): Navigation {
        $builds = new class {
            public int $count = 0;
        };

        $select = $this->createStub(Select::class);
        $select->method('order')->willReturnSelf();

        $collection = $this->createStub(CategoryCollection::class);
        $collection->method('setStoreId')->willReturnSelf();
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('addPathFilter')->willReturnSelf();
        $collection->method('getSelect')->willReturn($select);
        $collection->method('getIterator')->willReturn(new \ArrayIterator($categories));
        $collection->method('addAttributeToFilter')->willReturnCallback(
            static function ($attribute, $condition = null) use ($collection, &$filterLog) {
                $filterLog[] = [$attribute, $condition];

                return $collection;
            }
        );

        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturnCallback(
            static function () use ($collection, $builds) {
                $builds->count++;

                return $collection;
            }
        );

        $root = $this->createStub(Category::class);
        $root->method('getLevel')->willReturn($rootLevel);
        $root->method('getPath')->willReturn('1/2');

        $repository = $this->createStub(CategoryRepositoryInterface::class);
        $repository->method('get')->willReturn($root);

        return new Navigation(
            $this->storeManager(),
            $factory,
            $repository,
            $this->createStub(LoggerInterface::class)
        );
    }

    private function storeManager(): StoreManagerInterface
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(1);
        $store->method('getRootCategoryId')->willReturn(2);

        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return $storeManager;
    }

    private function category(
        int $id,
        int $parent,
        string $name,
        string $url,
        ?string $headerText = null,
        ?string $label = null
    ): Category {
        $category = $this->createStub(Category::class);
        $category->method('getData')->willReturnCallback(
            static fn (string $key = '') => match ($key) {
                Navigation::ATTRIBUTE_MENU_TEXT => $headerText,
                Navigation::ATTRIBUTE_MENU_LABEL => $label,
                default => null,
            }
        );
        $category->method('getId')->willReturn($id);
        $category->method('getParentId')->willReturn($parent);
        $category->method('getName')->willReturn($name);
        $category->method('getUrl')->willReturn($url);

        return $category;
    }

    /**
     * The cart's shipping total follows core: nothing until a method is chosen (Tax's shipping
     * block, displayShipping), and a virtual quote never has one. Printing it unconditionally
     * showed "shipping €0.00" on a cart of downloads.
     */
    #[DataProvider('shippingTotalProvider')]
    public function testTheShippingTotalShowsOnlyOnceAMethodIsChosen(
        bool $virtual,
        ?string $method,
        bool $expected,
        float $amount = 5.0
    ): void {
        // A real address over real data: the amount is a magic getter a stub cannot answer.
        $address = (new \ReflectionClass(Address::class))->newInstanceWithoutConstructor();
        $address->setData(['shipping_method' => $method, 'shipping_amount' => $amount]);
        $quote = $this->createStub(Quote::class);
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->method('isVirtual')->willReturn($virtual);

        $this->assertSame($expected, $this->estimator()->showsShippingTotal($quote));
    }

    /** @return array<string, array{0: bool, 1: ?string, 2: bool, 3?: float}> */
    public static function shippingTotalProvider(): array
    {
        return [
            'virtual quote' => [true, null, false],
            'virtual quote with a stale method' => [true, 'flatrate_flatrate', false],
            'physical, nothing chosen yet' => [false, null, false],
            'physical, method chosen' => [false, 'flatrate_flatrate', true],
            // Core shows a chosen free method as a 0.00 line; hiding zero amounts must not drop it.
            'physical, free shipping chosen' => [false, 'freeshipping_freeshipping', true, 0.0],
        ];
    }

    private function estimator(?DirectoryHelper $directoryHelper = null): ShippingEstimator
    {
        return new ShippingEstimator(
            $this->createStub(CountryCollectionFactory::class),
            $directoryHelper ?? $this->createStub(DirectoryHelper::class)
        );
    }

    private function quoteWith(Address $address): Quote
    {
        $quote = $this->createStub(Quote::class);
        $quote->method('getShippingAddress')->willReturn($address);

        return $quote;
    }

    /**
     * A real Rate, built without its constructor. Every accessor this view model reads is
     * DataObject magic rather than a declared method, so a mock would answer null to all five —
     * and the real `__call` over real data is both simpler and closer to what ships.
     */
    private function rate(string $code, string $carrier, string $method, float $price, string $error = ''): Rate
    {
        $rate = (new \ReflectionClass(Rate::class))->newInstanceWithoutConstructor();
        $rate->setData([
            'code' => $code,
            'carrier_title' => $carrier,
            'method_title' => $method,
            'price' => $price,
            'error_message' => $error,
        ]);

        return $rate;
    }
}
