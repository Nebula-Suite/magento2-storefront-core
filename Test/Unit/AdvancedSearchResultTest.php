<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\Escaper;
use Magento\Framework\Translate\InlineInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The criteria summary above the advanced search results.
 *
 * Core only turns a price or date range into text when both ends are in the request. A hand edited
 * URL that sends `price[currency]` alone, or one end only, leaves the raw array as the criterion's
 * value, and printing that raised "Array to string conversion" (a 500 in developer mode).
 */
final class AdvancedSearchResultTest extends TestCase
{
    private const TEMPLATE = __DIR__
        . '/../../../magento2-theme-frontend-nft/Magento_CatalogSearch/templates/advanced/result.phtml';

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function rangeProvider(): array
    {
        return [
            'both ends' => [['from' => '10', 'to' => '50', 'currency' => 'EUR'], '10 - 50'],
            'from only' => [['from' => '10', 'currency' => 'EUR'], '10 and greater'],
            'to only' => [['to' => '50', 'currency' => 'EUR'], 'up to 50'],
        ];
    }

    /**
     * @param array<string, string> $value
     */
    #[DataProvider('rangeProvider')]
    public function testAHalfSentRangeIsSummarisedAsText(array $value, string $expected): void
    {
        $html = $this->render([
            ['name' => 'Product Name', 'value' => 'bag'],
            ['name' => 'Price', 'value' => $value],
        ]);

        $this->assertStringContainsString('Price:</strong> ' . $expected . '</li>', $html);
    }

    public function testACurrencyWithoutARangeIsLeftOutOfTheSummary(): void
    {
        $html = $this->render([
            ['name' => 'Product Name', 'value' => 'bag'],
            ['name' => 'Price', 'value' => ['currency' => 'EUR']],
        ]);

        $this->assertStringContainsString('Product Name:</strong> bag</li>', $html);
        $this->assertStringNotContainsString('Price:', $html);
        $this->assertStringNotContainsString('Array', $html);
    }

    public function testAPlainValueIsPrintedAsEscapedText(): void
    {
        $html = $this->render([['name' => 'Product Name', 'value' => '<b>bag</b>']]);

        $this->assertStringContainsString('Product Name:</strong> &lt;b&gt;bag&lt;/b&gt;</li>', $html);
    }

    /**
     * Renders the template with a stub block holding the given criteria in the left column.
     *
     * @param list<array{name: string, value: mixed}> $criteria
     * @return string the rendered HTML
     */
    private function render(array $criteria): string
    {
        $block = new class ($criteria) {
            /**
             * @param list<array{name: string, value: mixed}> $criteria
             */
            public function __construct(private readonly array $criteria)
            {
            }

            public function getProductListHtml(): string
            {
                return '';
            }

            public function getResultCount(): int
            {
                return 1;
            }

            /**
             * @return array{left: list<array{name: string, value: mixed}>}
             */
            public function getSearchCriterias(): array
            {
                return ['left' => $this->criteria];
            }

            public function getFormUrl(): string
            {
                return 'https://shop.test/catalogsearch/advanced/';
            }
        };
        // escapeUrl() asks the object manager for the inline translator unless one is set.
        $escaper = new Escaper();
        (new \ReflectionProperty(Escaper::class, 'translateInline'))
            ->setValue($escaper, $this->createStub(InlineInterface::class));

        ob_start();
        try {
            (static function (object $block, Escaper $escaper): void {
                include self::TEMPLATE;
            })($block, $escaper);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }
}
