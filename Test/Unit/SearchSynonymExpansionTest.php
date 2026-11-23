<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Elasticsearch\SearchAdapter\Query\Builder\MatchQuery;
use Magento\Framework\Search\Request\QueryInterface as RequestQueryInterface;
use Magento\Search\Api\SynonymAnalyzerInterface;
use Nebula\NftCore\Plugin\Search\SynonymExpansion;
use PHPUnit\Framework\TestCase;

/**
 * Search Synonyms groups applied to the clauses core's OpenSearch match builder emits.
 *
 * The analyzer is faked with the shape core's SynonymAnalyzer returns: one entry per word, holding
 * the word's group or just the word.
 */
final class SearchSynonymExpansionTest extends TestCase
{
    /** @var array<string, list<string>> */
    private const GROUPS = [
        'wood' => ['timber', 'wood', 'lumber'],
        'tee' => ['tee shirt', 't-shirt'],
    ];

    public function testAWordInAGroupMatchesThroughEveryMember(): void
    {
        $clause = ['match' => ['_search' => ['query' => 'wood', 'boost' => 2, 'minimum_should_match' => '100%']]];

        $result = $this->expand(['bool' => ['should' => [$clause]]], [], 'should');

        $this->assertSame(
            ['dis_max' => ['queries' => [
                $clause,
                ['match' => ['_search' => ['query' => 'timber', 'boost' => 2, 'minimum_should_match' => '100%']]],
                ['match' => ['_search' => ['query' => 'lumber', 'boost' => 2, 'minimum_should_match' => '100%']]],
            ]]],
            $result['bool']['should'][0]
        );
    }

    public function testATermWithoutAGroupIsLeftAlone(): void
    {
        $query = ['bool' => ['should' => [['match' => ['_search' => ['query' => 'oak chair']]]]]];

        $this->assertSame($query, $this->expand($query, [], 'should'));
    }

    public function testClausesFromEarlierQueriesAreNotTouched(): void
    {
        $earlier = ['match' => ['sku' => ['query' => 'wood']]];
        $own = ['match' => ['name' => ['query' => 'wood']]];

        $result = $this->expand(['bool' => ['should' => [$earlier, $own]]], ['bool' => ['should' => [$earlier]]], 'should');

        $this->assertSame($earlier, $result['bool']['should'][0]);
        $this->assertArrayHasKey('dis_max', $result['bool']['should'][1]);
    }

    public function testAPhraseStaysAPhraseAndOnlyOneWordIsSwapped(): void
    {
        $clause = ['match_phrase' => ['name' => ['query' => 'oak wood']]];

        $queries = $this->expand(['bool' => ['should' => [$clause]]], [], 'should')['bool']['should'][0]['dis_max']['queries'];

        $this->assertSame(
            [$clause, ['match_phrase' => ['name' => ['query' => 'oak timber']]], ['match_phrase' => ['name' => ['query' => 'oak lumber']]]],
            $queries
        );
    }

    public function testAMultiWordSynonymIsSwappedWhole(): void
    {
        $this->assertSame(['blue t-shirt'], $this->plugin()->variants('blue tee shirt'));
    }

    public function testANotQueryExpandsUnderMustNot(): void
    {
        $result = $this->expand(['bool' => ['must_not' => [['match' => ['name' => ['query' => 'wood']]]]]], [], 'not');

        $this->assertArrayHasKey('dis_max', $result['bool']['must_not'][0]);
    }

    public function testTheAnalyzerIsAskedOncePerText(): void
    {
        $analyzer = $this->createMock(SynonymAnalyzerInterface::class);
        $analyzer->expects($this->once())->method('getSynonymsForPhrase')->willReturn([['wood']]);
        $plugin = new SynonymExpansion($analyzer);

        $plugin->variants('wood');
        $plugin->variants('wood');
    }

    /**
     * @param array<string, mixed> $result
     * @param array<string, mixed> $selectQuery
     * @return array<string, mixed>
     */
    private function expand(array $result, array $selectQuery, string $conditionType): array
    {
        return $this->plugin()->afterBuild(
            $this->createStub(MatchQuery::class),
            $result,
            $selectQuery,
            $this->createStub(RequestQueryInterface::class),
            $conditionType
        );
    }

    private function plugin(): SynonymExpansion
    {
        $analyzer = $this->createStub(SynonymAnalyzerInterface::class);
        $analyzer->method('getSynonymsForPhrase')->willReturnCallback(
            static function (string $phrase): array {
                $words = explode(' ', $phrase);
                $result = [];
                foreach ($words as $word) {
                    $result[] = self::GROUPS[strtolower($word)] ?? [$word];
                }

                return $result;
            }
        );

        return new SynonymExpansion($analyzer);
    }
}
