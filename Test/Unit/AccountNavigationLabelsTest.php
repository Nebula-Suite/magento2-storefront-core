<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\DataObject;
use Magento\Framework\Phrase;
use Magento\Framework\Phrase\RendererInterface;
use PHPUnit\Framework\TestCase;

/**
 * Module links in the account navigation are translated the way stock's link blocks translate them.
 *
 * A module declares its label in layout XML, often without translate="true". Stock prints it through
 * __() at render time, so the template has to as well, or those links stay English on every other
 * locale. The template runs here whole, against a stub block and a renderer that knows one translation.
 */
final class AccountNavigationLabelsTest extends TestCase
{
    private const TEMPLATE = __DIR__
        . '/../../../magento2-theme-frontend-nft/Magento_Customer/templates/account/navigation.phtml';

    protected function setUp(): void
    {
        Phrase::setRenderer(new class implements RendererInterface {
            /**
             * @param array<int,string> $source
             * @param array<string,mixed> $arguments
             */
            public function render(array $source, array $arguments): string
            {
                return str_replace('My Invoices', 'Mijn facturen', (string) end($source));
            }
        });
    }

    protected function tearDown(): void
    {
        Phrase::setRenderer(new \Magento\Framework\Phrase\Renderer\Placeholder());
    }

    public function testAModuleLinkLabelIsTranslated(): void
    {
        $html = $this->render(new DataObject(['label' => 'My Invoices']));

        $this->assertStringContainsString('Mijn facturen', $html);
        $this->assertStringNotContainsString('My Invoices', $html);
    }

    public function testALabelThatIsAlreadyAPhraseIsTranslatedOnce(): void
    {
        $html = $this->render(new DataObject(['label' => __('My Invoices')]));

        $this->assertStringContainsString('Mijn facturen', $html);
        $this->assertStringNotContainsString('My Invoices', $html);
    }

    /**
     * @param DataObject $label the module link block, with a label and an href
     * @return string the rendered navigation
     */
    private function render(DataObject $label): string
    {
        $label->setData('href', '/invoices');
        $link = new class ($label->getData()) extends DataObject {
            public function getNameInLayout(): string
            {
                return 'invoices-link';
            }

            public function getHref(): string
            {
                return (string) $this->getData('href');
            }
        };

        $block = new class ($link) {
            public function __construct(private readonly object $link)
            {
            }

            public function getData(string $key): mixed
            {
                return null;
            }

            public function getRequest(): object
            {
                return new class {
                    public function getFullActionName(): string
                    {
                        return 'customer_account_index';
                    }
                };
            }

            public function getNameInLayout(): string
            {
                return 'customer_account_navigation';
            }

            /**
             * @return array<int, object>
             */
            public function getLinks(): array
            {
                return [$this->link];
            }

            public function renderLink(object $link): string
            {
                return '';
            }

            public function getUrl(string $route): string
            {
                return '/' . $route;
            }
        };

        $escaper = new class {
            public function escapeHtml(mixed $text): string
            {
                return htmlspecialchars((string) $text);
            }

            public function escapeHtmlAttr(mixed $text): string
            {
                return htmlspecialchars((string) $text);
            }

            public function escapeUrl(mixed $text): string
            {
                return htmlspecialchars((string) $text);
            }
        };
        $run = static function (object $block, object $escaper): string {
            ob_start();
            try {
                include self::TEMPLATE;
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }

            return (string) ob_get_clean();
        };

        return $run($block, $escaper);
    }
}
