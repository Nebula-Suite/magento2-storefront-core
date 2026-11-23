<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Search;

use Magento\Elasticsearch\SearchAdapter\Query\Builder\MatchQuery;
use Magento\Framework\Search\Request\Query\BoolExpression;
use Magento\Framework\Search\Request\QueryInterface as RequestQueryInterface;
use Magento\Search\Api\SynonymAnalyzerInterface;

/**
 * Applies the admin's Search Synonyms groups to full-text queries on OpenSearch.
 *
 * Core runs the synonyms preprocessor only in the MySQL adapter. Its approach, joining every
 * synonym into one string, would also turn `minimum_should_match: 100%` into "match all synonyms"
 * and a quoted phrase into a phrase of synonyms. So each clause the builder adds is kept as is and
 * offered beside one copy per alternative, with one synonym swapped in, under a `dis_max`: a
 * product matches when any variant matches and scores as its best variant.
 */
class SynonymExpansion
{
    /** Bounds the query size when a long term hits several large groups. */
    private const MAX_VARIANTS = 20;

    /** @var array<string, list<string>> */
    private array $variantsByText = [];

    /**
     * @param SynonymAnalyzerInterface $synonymAnalyzer
     */
    public function __construct(
        private readonly SynonymAnalyzerInterface $synonymAnalyzer
    ) {
    }

    /**
     * Wraps every clause this build call added in a `dis_max` over its synonym variants.
     *
     * @param MatchQuery $subject
     * @param array<string, mixed> $result
     * @param array<string, mixed> $selectQuery
     * @param RequestQueryInterface $requestQuery
     * @param string $conditionType
     * @return array<string, mixed>
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterBuild(
        MatchQuery $subject,
        array $result,
        array $selectQuery,
        RequestQueryInterface $requestQuery,
        $conditionType
    ): array {
        $condition = $conditionType === BoolExpression::QUERY_CONDITION_NOT
            ? MatchQuery::QUERY_CONDITION_MUST_NOT
            : (string) $conditionType;

        $clauses = $result['bool'][$condition] ?? null;
        if (!is_array($clauses)) {
            return $result;
        }

        $before = $selectQuery['bool'][$condition] ?? [];
        $offset = is_array($before) ? count($before) : 0;

        foreach (array_slice($clauses, $offset, null, true) as $index => $clause) {
            if (is_array($clause)) {
                $result['bool'][$condition][$index] = $this->expandClause($clause);
            }
        }

        return $result;
    }

    /**
     * One `match`-type clause, or a `dis_max` of it and its synonym variants.
     *
     * @param array<string, mixed> $clause
     * @return array<string, mixed>
     */
    private function expandClause(array $clause): array
    {
        if (count($clause) !== 1) {
            return $clause;
        }
        $type = (string) array_key_first($clause);
        $fields = $clause[$type];
        if (!is_array($fields) || count($fields) !== 1) {
            return $clause;
        }
        $field = (string) array_key_first($fields);
        $params = $fields[$field];
        if (!is_array($params) || !is_string($params['query'] ?? null)) {
            return $clause;
        }

        $variants = $this->variants($params['query']);
        if ($variants === []) {
            return $clause;
        }

        $queries = [$clause];
        foreach ($variants as $variant) {
            $queries[] = [$type => [$field => ['query' => $variant] + $params]];
        }

        return ['dis_max' => ['queries' => $queries]];
    }

    /**
     * The text with one word or phrase at a time replaced by another member of its group.
     *
     * The analyzer returns one entry per word of the text, holding that word's group (or just the
     * word). A multi word synonym ("tee shirt") is reported at its first word, so the span to swap
     * is the longest group member that the text spells out from there.
     *
     * @param string $text
     * @return list<string>
     */
    public function variants(string $text): array
    {
        if (isset($this->variantsByText[$text])) {
            return $this->variantsByText[$text];
        }

        $normalized = (string) preg_replace('/ {2,}/', ' ', $text);
        $words = explode(' ', $normalized);
        $groups = $this->synonymAnalyzer->getSynonymsForPhrase($normalized);

        $seen = [mb_strtolower($normalized) => true];
        $variants = [];
        foreach ($groups as $offset => $group) {
            if (!is_array($group) || count($group) < 2 || !isset($words[$offset])) {
                continue;
            }
            $members = array_values(array_filter(
                array_map(static fn ($member): string => trim((string) $member), $group),
                static fn (string $member): bool => $member !== ''
            ));
            $span = $this->spanAt($words, (int) $offset, $members);
            if ($span === 0) {
                continue;
            }
            foreach ($members as $member) {
                $variant = implode(' ', array_merge(
                    array_slice($words, 0, (int) $offset),
                    [$member],
                    array_slice($words, (int) $offset + $span)
                ));
                $key = mb_strtolower($variant);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $variants[] = $variant;
                if (count($variants) >= self::MAX_VARIANTS) {
                    break 2;
                }
            }
        }

        return $this->variantsByText[$text] = $variants;
    }

    /**
     * How many words from $offset spell out a member of the group, 0 when none does.
     *
     * @param list<string> $words
     * @param int $offset
     * @param list<string> $members
     * @return int
     */
    private function spanAt(array $words, int $offset, array $members): int
    {
        $span = 0;
        foreach ($members as $member) {
            $length = count(preg_split('/\s+/', $member) ?: []);
            if ($length <= $span || $offset + $length > count($words)) {
                continue;
            }
            $spelled = implode(' ', array_slice($words, $offset, $length));
            $memberText = (string) preg_replace('/\s+/', ' ', $member);
            if (mb_strtolower($spelled) === mb_strtolower($memberText)) {
                $span = $length;
            }
        }

        return $span;
    }
}
