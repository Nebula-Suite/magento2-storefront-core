<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the theme's order pages must keep that the base layout reset would otherwise take away,
 * read from the theme's own files.
 *
 * Reorder: core's reorder actions take POST only, so a link returns 404 and reorders nothing.
 * Print: core's print handle drops the storefront chrome, and the reset strips it. Heading: guest
 * and print pages have no account shell, so without their own title block they show no order
 * number at all.
 */
final class OrderPagesLayoutTest extends TestCase
{
    private const THEME = __DIR__ . '/../../../magento2-theme-frontend-nft';

    public function testReorderIsAPostFormCarryingAFormKey(): void
    {
        $template = (string) file_get_contents(self::THEME . '/Magento_Sales/templates/order/view.phtml');

        $this->assertDoesNotMatchRegularExpression('/<a\b[^\n]*reorder/i', $template, 'a reorder link is a GET, which core answers with 404');
        $this->assertMatchesRegularExpression(
            // Per line, not [^>]*: the PHP echo inside the form tag contains ">" characters.
            '/<form\b[^\n]*reorder[^\n]*method="post"[^\n]*\n.*?getBlockHtml\(\'formkey\'\).*?<\/form>/s',
            $template,
            'Reorder must post to the reorder action with the form key'
        );
    }

    public function testPrintPagesDropTheStorefrontChrome(): void
    {
        $xml = simplexml_load_file(self::THEME . '/Magento_Theme/layout/print.xml');
        $this->assertNotFalse($xml, 'print.xml must parse');

        foreach (['nft.header', 'nft.footer', 'breadcrumbs'] as $name) {
            $this->assertNotEmpty(
                $xml->xpath(sprintf('//referenceBlock[@name="%s"][@remove="true"]', $name)),
                "print.xml removes $name"
            );
        }
    }

    /**
     * Guest and print pages pull in one title block under the theme's own name. Under
     * page.main.title it never renders: core's reset layouts keep a page.main.title reference that
     * merges before the theme's block and takes the name.
     *
     * @param string $layout a layout file under the theme, relative to it
     */
    #[DataProvider('pagesWithoutTheAccountShell')]
    public function testAPageWithoutTheAccountShellShowsTheOrderNumber(string $layout): void
    {
        $xml = simplexml_load_file(self::THEME . '/' . $layout);
        $this->assertNotFalse($xml, "$layout must parse");

        $this->assertNotEmpty($xml->xpath('//update[@handle="nft_order_page_title"]'), "$layout pulls in the order page title");
        $this->assertEmpty($xml->xpath('//block[@name="page.main.title"]'), "$layout must not declare page.main.title; it would never render");
    }

    public function testTheSharedTitleHandleDeclaresTheTitleUnderItsOwnName(): void
    {
        $xml = simplexml_load_file(self::THEME . '/Magento_Sales/layout/nft_order_page_title.xml');
        $this->assertNotFalse($xml, 'nft_order_page_title.xml must parse');
        $this->assertNotEmpty(
            $xml->xpath('//block[@name="nft.order.title"][@class="Magento\Theme\Block\Html\Title"]'),
            'the handle declares the title, which carries the order number the controller sets'
        );
    }

    /** @return array<string, array{string}> */
    public static function pagesWithoutTheAccountShell(): array
    {
        return [
            'every print page' => ['Magento_Theme/layout/print.xml'],
            'guest order' => ['Magento_Sales/layout/sales_guest_view.xml'],
            'guest invoices' => ['Magento_Sales/layout/sales_guest_invoice.xml'],
            'guest refunds' => ['Magento_Sales/layout/sales_guest_creditmemo.xml'],
            'guest shipments' => ['Magento_Shipping/layout/sales_guest_shipment.xml'],
        ];
    }
}
