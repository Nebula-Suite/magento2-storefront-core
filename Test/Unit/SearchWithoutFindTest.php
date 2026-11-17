<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\Escaper;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\ZendEscaper;
use Nebula\NftCore\ViewModel\OptionalViewModel;
use PHPUnit\Framework\TestCase;

/**
 * The Free search result page and its filters, with Nebula_Find absent (Siteation/nebula-frontend#1298).
 *
 * Find is Pro. The theme reaches it only through an empty child block and OptionalViewModel, so
 * without it the page renders core's results and core's filter links.
 */
final class SearchWithoutFindTest extends TestCase
{
    private const THEME = __DIR__ . '/../../../magento2-theme-frontend-nft/';

    public function testTheResultPageRendersWithoutTheFindGroups(): void
    {
        $block = new class () {
            /** @var list<string> */
            public array $asked = [];

            public function getProductListHtml(): string
            {
                return '<ul data-products></ul>';
            }

            public function getChildHtml(string $alias): string
            {
                $this->asked[] = $alias;

                return '';
            }

            public function getResultCount(): int
            {
                return 3;
            }
        };

        $html = $this->render('Magento_CatalogSearch/templates/result.phtml', $block);

        $this->assertContains('nebula_find_groups', $block->asked);
        $this->assertStringContainsString('<ul data-products></ul>', $html);
        $this->assertStringNotContainsString('nebula-find-groups', $html);
    }

    public function testTheFiltersFallBackToCoreLinks(): void
    {
        $optional = new class () extends OptionalViewModel {
            public function __construct()
            {
            }

            public function get(string $class): ?object
            {
                return null;
            }
        };
        $item = new class () {
            public function getCount(): int
            {
                return 4;
            }

            public function getLabel(): string
            {
                return 'Red';
            }

            public function getValueString(): string
            {
                return '12';
            }

            public function getUrl(): string
            {
                return 'https://shop.test/catalogsearch/result/?q=bag&color=12';
            }

            public function getData(string $key): mixed
            {
                return null;
            }
        };
        $block = new class ($optional) {
            public function __construct(private readonly OptionalViewModel $optional)
            {
            }

            public function getData(string $key): mixed
            {
                return $key === 'optional' ? $this->optional : null;
            }
        };

        $html = $this->render('Magento_LayeredNavigation/templates/layer/filter.phtml', $block, [
            'filterItems' => [$item],
        ]);

        $this->assertStringContainsString('href="https://shop.test/catalogsearch/result/?q=bag&amp;color=12"', $html);
        $this->assertStringContainsString('aria-label="Red,&#x20;4&#x20;products"', $html);
        $this->assertStringNotContainsString('<fieldset', $html);
        $this->assertStringNotContainsString('<input', $html);
    }

    /**
     * Includes a theme template with the given block and extra variables.
     *
     * @param string $template path below the theme package
     * @param object $block
     * @param array<string, mixed> $vars
     * @return string the rendered HTML
     */
    private function render(string $template, object $block, array $vars = []): string
    {
        // The escaper asks the object manager for these two unless they are set.
        $escaper = new Escaper();
        (new \ReflectionProperty(Escaper::class, 'translateInline'))
            ->setValue($escaper, $this->createStub(InlineInterface::class));
        (new \ReflectionProperty(Escaper::class, 'escaper'))->setValue($escaper, new ZendEscaper());

        ob_start();
        try {
            (static function (object $block, Escaper $escaper, array $vars, string $file): void {
                extract($vars);
                include $file;
            })($block, $escaper, $vars, self::THEME . $template);
        } finally {
            $html = (string) ob_get_clean();
        }

        return $html;
    }
}
