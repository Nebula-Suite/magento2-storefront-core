<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\NftCore\Model\Speculation\RuleSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The speculation ruleset tells the browser to fetch pages nobody asked for, so the exclusions are
 * what keep it off the cart, checkout and account pages. A wrongly built pattern does not fail
 * loudly, it just stops matching.
 */
class RuleSetTest extends TestCase
{
    private const METHOD = 'nebula_nft/speculation_rules/method';
    private const EAGERNESS = 'nebula_nft/speculation_rules/eagerness';
    private const DEFAULT_PATHS = [
        'checkout', 'customer', 'wishlist', 'sales', 'paypal', 'catalog/product_compare',
        'review/product/post', 'newsletter/manage', 'stores/store/redirect', 'search', 'catalogsearch',
    ];

    #[DataProvider('offProvider')]
    public function testOnlyThePrefetchAndPrerenderMethodsTurnItOn(mixed $method): void
    {
        $ruleSet = $this->ruleSet([self::METHOD => $method]);

        $this->assertFalse($ruleSet->isEnabled());
        $this->assertSame('', $ruleSet->toJson());
    }

    /** @return array<string, array{mixed}> */
    public static function offProvider(): array
    {
        return ['unset' => [null], 'empty' => [''], 'unknown' => ['preload'], 'wrong case' => ['Prefetch']];
    }

    #[DataProvider('onProvider')]
    public function testTheConfiguredMethodIsTheRuleKey(string $method): void
    {
        $ruleSet = $this->ruleSet([self::METHOD => $method]);
        $json = $this->decode($ruleSet->toJson());

        $this->assertTrue($ruleSet->isEnabled());
        $this->assertSame('nebula-nft', $json['tag']);
        $this->assertSame([$method], array_values(array_diff(array_keys($json), ['tag'])));
        $this->assertSame('document', $json[$method][0]['source']);
    }

    /** @return array<string, array{string}> */
    public static function onProvider(): array
    {
        return ['prefetch' => ['prefetch'], 'prerender' => ['prerender']];
    }

    #[DataProvider('eagernessProvider')]
    public function testEagernessDefaultsToModerate(mixed $stored, string $expected): void
    {
        $json = $this->decode($this->ruleSet([self::METHOD => 'prefetch', self::EAGERNESS => $stored])->toJson());

        $this->assertSame($expected, $json['prefetch'][0]['eagerness']);
    }

    /** @return array<string, array{mixed, string}> */
    public static function eagernessProvider(): array
    {
        return [
            'unset' => [null, 'moderate'],
            'empty' => ['', 'moderate'],
            'stored' => ['conservative', 'conservative'],
        ];
    }

    #[DataProvider('prefixProvider')]
    public function testTheRuleStaysInsideTheStorePrefix(string $baseUrl, string $prefix): void
    {
        $json = $this->decode($this->ruleSet([self::METHOD => 'prefetch'], paths: ['checkout'], baseUrl: $baseUrl)->toJson());
        $conditions = $this->conditions($json);

        $this->assertSame($prefix . '/*', $conditions[0]['href_matches']);
        $this->assertContains($prefix . '/checkout/*', $this->excludedPatterns($json));
    }

    /** @return array<string, array{string, string}> */
    public static function prefixProvider(): array
    {
        return [
            'root store' => ['https://shop.test/', ''],
            'root store without slash' => ['https://shop.test', ''],
            'store code in links' => ['https://shop.test/default/', '/default'],
            'path prefixed store' => ['https://shop.test/nl/', '/nl'],
            'deeper prefix' => ['https://shop.test/eu/nl', '/eu/nl'],
        ];
    }

    #[DataProvider('defaultPathProvider')]
    public function testEachPrivatePathIsExcludedWithItsDescendants(string $path): void
    {
        $patterns = $this->excludedPatterns($this->decode($this->defaultRuleSet()->toJson()));

        $this->assertContains('/' . $path, $patterns);
        $this->assertContains('/' . $path . '/*', $patterns);
    }

    /** @return array<string, array{string}> */
    public static function defaultPathProvider(): array
    {
        return array_combine(self::DEFAULT_PATHS, array_map(static fn (string $p): array => [$p], self::DEFAULT_PATHS));
    }

    public function testAPathDoesNotCatchASiblingThatSharesItsStart(): void
    {
        $patterns = $this->excludedPatterns($this->decode($this->ruleSet(
            [self::METHOD => 'prefetch'],
            paths: ['customer']
        )->toJson()));

        $this->assertSame(['/customer', '/customer/*'], $patterns);
        $this->assertNotContains('/customer*', $patterns);
    }

    #[DataProvider('pathEntryProvider')]
    public function testPathEntriesAreTolerated(string $entry): void
    {
        $patterns = $this->excludedPatterns($this->decode($this->ruleSet(
            [self::METHOD => 'prefetch'],
            paths: [$entry]
        )->toJson()));

        $this->assertSame(['/promo', '/promo/*'], $patterns);
    }

    /** @return array<string, array{string}> */
    public static function pathEntryProvider(): array
    {
        return ['plain' => ['promo'], 'leading slash' => ['/promo'], 'trailing slash' => ['promo/'], 'padded' => ['  /promo/ ']];
    }

    public function testEmptyAndDuplicateEntriesAreDropped(): void
    {
        $json = $this->decode($this->ruleSet(
            [self::METHOD => 'prefetch'],
            paths: ['', ' ', '/', 'promo', '/promo/'],
            fileTypes: ['', '.', 'pdf', '.pdf'],
            markers: ['', ' ', '.a', '.a']
        )->toJson());

        $this->assertSame(['/promo', '/promo/*', '/*.pdf'], $this->excludedPatterns($json));
        $this->assertSame(['.a'], $this->conditions($json)[2]['not']['selector_matches']);
    }

    #[DataProvider('fileTypeProvider')]
    public function testFileTypesMatchWithAndWithoutTheDot(string $entry): void
    {
        $patterns = $this->excludedPatterns($this->decode($this->ruleSet(
            [self::METHOD => 'prefetch'],
            fileTypes: [$entry],
            baseUrl: 'https://shop.test/nl/'
        )->toJson()));

        $this->assertSame(['/nl/*.pdf'], $patterns);
    }

    /** @return array<string, array{string}> */
    public static function fileTypeProvider(): array
    {
        return ['with dot' => ['.pdf'], 'without dot' => ['pdf']];
    }

    public function testMarkerSelectorsAreListedAndBlankOnesDropped(): void
    {
        $conditions = $this->conditions($this->decode($this->ruleSet(
            [self::METHOD => 'prefetch'],
            markers: ['[data-x]', ' ', '[target]']
        )->toJson()));

        $this->assertSame(['[data-x]', '[target]'], $conditions[2]['not']['selector_matches']);
    }

    public function testNoMarkersMeansNoSelectorCondition(): void
    {
        $conditions = $this->conditions($this->decode($this->ruleSet([self::METHOD => 'prefetch'], markers: [' '])->toJson()));

        $this->assertCount(2, $conditions);
    }

    public function testExtraExclusionsApplyToOneCallOnly(): void
    {
        $ruleSet = $this->ruleSet([self::METHOD => 'prefetch'], paths: ['customer']);

        $with = $this->excludedPatterns($this->decode($ruleSet->toJson(['/landing/'])));
        $without = $this->excludedPatterns($this->decode($ruleSet->toJson()));

        $this->assertSame(['/customer', '/customer/*', '/landing', '/landing/*'], $with);
        $this->assertSame(['/customer', '/customer/*'], $without);
    }

    public function testPatternOperatorsInAnEntryAreEscaped(): void
    {
        $patterns = $this->excludedPatterns($this->decode($this->ruleSet(
            [self::METHOD => 'prefetch'],
            paths: ['a*b(c)']
        )->toJson()));

        $this->assertSame(['/a\\*b\\(c\\)', '/a\\*b\\(c\\)/*'], $patterns);
    }

    public function testTheJsonCannotCloseTheScriptItIsEmbeddedIn(): void
    {
        $raw = $this->ruleSet(
            [self::METHOD => 'prefetch'],
            paths: ['</script><b>&'],
            markers: ['a[title="</script>"]']
        )->toJson();

        $this->assertStringNotContainsString('<', $raw);
        $this->assertStringNotContainsString('>', $raw);
        $this->assertStringNotContainsString('&', $raw);
        $this->assertSame('/</script><b>&', $this->excludedPatterns($this->decode($raw))[0]);
    }

    public function testSlashesAreLeftUnescaped(): void
    {
        $raw = $this->defaultRuleSet()->toJson();

        $this->assertStringNotContainsString('\\/', $raw);
        $this->assertStringContainsString('"/checkout/*"', $raw);
    }

    /**
     * @param array<string, mixed> $config
     * @param list<string> $paths
     * @param list<string> $fileTypes
     * @param list<string> $markers
     */
    private function ruleSet(
        array $config,
        array $paths = [],
        array $fileTypes = [],
        array $markers = [],
        string $baseUrl = 'https://shop.test/'
    ): RuleSet {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path): mixed => $config[$path] ?? null);

        $store = $this->createStub(Store::class);
        $store->method('getBaseUrl')->willReturnCallback(
            static fn (string $type): string => $type === UrlInterface::URL_TYPE_LINK ? $baseUrl : 'https://shop.test/'
        );
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        return new RuleSet($scopeConfig, $storeManager, $paths, $fileTypes, $markers);
    }

    private function defaultRuleSet(): RuleSet
    {
        return $this->ruleSet([self::METHOD => 'prefetch'], paths: self::DEFAULT_PATHS);
    }

    /** @return array<string, mixed> */
    private function decode(string $json): array
    {
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $json
     * @return list<array<string, mixed>>
     */
    private function conditions(array $json): array
    {
        return $json['prefetch'][0]['where']['and'];
    }

    /**
     * @param array<string, mixed> $json
     * @return list<string>
     */
    private function excludedPatterns(array $json): array
    {
        return array_column($this->conditions($json)[1]['not']['or'], 'href_matches');
    }
}
