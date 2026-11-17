<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Block\Product\ImageFactory;
use Magento\Catalog\Model\Layer;
use Magento\Catalog\Model\Layer\Resolver as LayerResolver;
use Magento\Catalog\Model\ResourceModel\Product\Collection as ProductCollection;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Search\Model\Query;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Nebula\NftCore\Controller\Search\Suggest;
use Nebula\NftCore\Model\Search\ProductSuggestions;

/**
 * The search-suggestion endpoint that replaced the header dropdown's GraphQL call.
 *
 * Two things here are worth a test and the rest is plumbing.
 *
 * The first is the short-query guard, and it fails in the worst direction. Below
 * `catalog/search/min_query_length` the search layer's CollectionFilter plugin skips
 * `addSearchFilter` entirely, so the collection comes back **unfiltered** — the endpoint would
 * answer a two-letter query with the first six products in the catalog, ranked by nothing,
 * looking exactly like a working autocomplete with poor relevance. Nothing throws and nothing
 * logs. So what is asserted is that the layer is never created at all, not that the result was
 * empty: an empty result is what a correct query with no matches also returns.
 *
 * The second is the witness. The controller swallows a search-engine failure so the dropdown
 * degrades instead of 500ing, which means the log line is the only evidence anywhere that the
 * feature is down. A catch that logs nothing would pass every other test in this file.
 */
final class SearchSuggestTest extends TestCase
{
    private const MIN_LENGTH = 3;
    private const MAX_LENGTH = 128;

    public function testATooShortQueryNeverReachesTheSearchLayer(): void
    {
        $layerResolver = $this->createMock(LayerResolver::class);
        $layerResolver->expects($this->never())->method('create');

        $this->assertSame([], $this->suggestionsFor('sh', $layerResolver));
    }

    public function testAnEmptyQueryNeverReachesTheSearchLayer(): void
    {
        $layerResolver = $this->createMock(LayerResolver::class);
        $layerResolver->expects($this->never())->method('create');

        $this->assertSame([], $this->suggestionsFor('', $layerResolver));
    }

    public function testAWhitespaceOnlyQueryNeverReachesTheSearchLayer(): void
    {
        // '   sh   ' trims to two characters. Measuring the untrimmed string would
        // put a blank term to the engine and filter on it.
        $layerResolver = $this->createMock(LayerResolver::class);
        $layerResolver->expects($this->never())->method('create');

        $this->assertSame([], $this->suggestionsFor('   sh   ', $layerResolver));
    }

    public function testAnOverlongQueryNeverReachesTheSearchLayer(): void
    {
        $layerResolver = $this->createMock(LayerResolver::class);
        $layerResolver->expects($this->never())->method('create');

        $this->assertSame([], $this->suggestionsFor(str_repeat('a', self::MAX_LENGTH + 1), $layerResolver));
    }

    public function testAQueryAtTheMinimumLengthIsPutToTheSearchLayer(): void
    {
        $layerResolver = $this->searchLayer();
        $layerResolver->expects($this->once())
            ->method('create')
            ->with(LayerResolver::CATALOG_LAYER_SEARCH);

        $this->assertSame([], $this->suggestionsFor('shi', $layerResolver));
    }

    public function testResultsAreOrderedByRelevanceLikeTheSearchResultsPage(): void
    {
        // Relevance is not the collection's default. Without this the endpoint answers
        // with the first six of an unordered match set, which is neither an empty result
        // nor an error — it is six real products in an order nobody asked for, which
        // reads as bad search rather than as a bug. Measured against the sample catalog
        // before the fix: "jacket" led with a tote bag and a gym kit.
        $collection = $this->createMock(ProductCollection::class);
        $collection->expects($this->once())->method('setOrder')->with('relevance', 'desc');
        $collection->method('setPageSize')->willReturnSelf();
        $collection->method('setCurPage')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));

        $layer = $this->createStub(Layer::class);
        $layer->method('getProductCollection')->willReturn($collection);

        $layerResolver = $this->createStub(LayerResolver::class);
        $layerResolver->method('get')->willReturn($layer);

        $this->assertSame([], $this->suggestionsFor('jacket', $layerResolver));
    }

    public function testAFailingSearchEngineLeavesALogLineAndAnEmptyResult(): void
    {
        $layerResolver = $this->createStub(LayerResolver::class);
        $layerResolver->method('create')->willThrowException(new \RuntimeException('opensearch is down'));

        $logger = $this->createMock(LoggerInterface::class);
        // Named after the query, because a suggest failure that reproduces on one
        // term and not another is otherwise unfindable from the log alone.
        $logger->expects($this->once())
            ->method('error')
            ->with($this->stringContains('shirt'), $this->arrayHasKey('exception'));

        $this->assertSame([], $this->suggestionsFor('shirt', $layerResolver, $logger));
    }

    // ── harness ──────────────────────────────────────────────────────────────────────────────

    /**
     * Execute the controller for one query and return the items it answered with.
     *
     * @return array<int, array<string, string>>
     */
    private function suggestionsFor(
        string $queryText,
        LayerResolver $layerResolver,
        ?LoggerInterface $logger = null
    ): array {
        $payload = [];

        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnCallback(
            function (array $data) use (&$payload, $json): Json {
                $payload = $data;

                return $json;
            }
        );

        // Both of these carry an assertion rather than just a return value: the
        // result must be JSON (an HTML result would render the layout into the
        // dropdown), and the term must be read from `q`, which is the parameter
        // the search form already submits and the name the search layer reads.
        $resultFactory = $this->createMock(ResultFactory::class);
        $resultFactory->expects($this->once())
            ->method('create')
            ->with(ResultFactory::TYPE_JSON)
            ->willReturn($json);

        $request = $this->createMock(RequestInterface::class);
        $request->expects($this->once())->method('getParam')->with('q', '')->willReturn($queryText);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): string => match ($path) {
                Query::XML_PATH_MIN_QUERY_LENGTH => (string) self::MIN_LENGTH,
                Query::XML_PATH_MAX_QUERY_LENGTH => (string) self::MAX_LENGTH,
                default => '',
            }
        );

        $controller = new Suggest(
            $resultFactory,
            $request,
            new ProductSuggestions(
                $scopeConfig,
                $layerResolver,
                $this->createStub(ImageFactory::class),
                $this->createStub(PriceCurrencyInterface::class)
            ),
            $logger ?? $this->createStub(LoggerInterface::class)
        );
        $controller->execute();

        return $payload['items'] ?? [];
    }

    /**
     * A resolver whose layer yields an empty, chainable product collection.
     *
     * @return LayerResolver&MockObject the caller owns the expectation on create()
     */
    private function searchLayer(): LayerResolver&MockObject
    {
        $collection = $this->createStub(ProductCollection::class);
        $collection->method('setPageSize')->willReturnSelf();
        $collection->method('setCurPage')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([]));

        $layer = $this->createStub(Layer::class);
        $layer->method('getProductCollection')->willReturn($collection);

        $layerResolver = $this->createMock(LayerResolver::class);
        $layerResolver->method('get')->willReturn($layer);

        return $layerResolver;
    }
}
