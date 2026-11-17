<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\LayoutStrip\Model\ElementIndex;
use Nebula\LayoutStrip\Model\LayoutXmlStripper;
use PHPUnit\Framework\TestCase;

/**
 * Stock layout instructions the layout strip takes away from a block the theme re-adds.
 *
 * The theme re-declares a stock block, the strip drops the `<action>` calls and
 * `<referenceBlock>` arguments core gave it, and nothing errors: the page just loses
 * behaviour. That happened twice (the review pager, then the search toolbar's sort order in
 * #419). This lists every such instruction on the main storefront handles and compares it with
 * `_files/stock-layout-drops.php`, so a new one fails here instead of on a page.
 *
 * A drop counts only when the theme declares the owning block by name and does not repeat
 * the instruction for it on a handle the page loads. A block the theme never declares takes
 * its instructions with it, which is a different decision from forgetting one.
 *
 * Core layout is read from the harness's own Magento packages, so a module the harness does
 * not install is not checked.
 */
final class StockLayoutDropsTest extends TestCase
{
    private const THEME = __DIR__ . '/../../../magento2-theme-frontend-nft';

    private const VENDOR = __DIR__ . '/../../../../vendor';

    private const HANDLES = [
        'default',
        'cms_index_index',
        'cms_page_view',
        'catalog_category_view',
        'catalog_product_view',
        'catalogsearch_result_index',
        'catalogsearch_advanced_index',
        'catalogsearch_advanced_result',
        'review_product_list',
        'checkout_cart_index',
        'customer_account',
        'customer_account_index',
        'customer_account_login',
        'customer_account_create',
        'wishlist_index_index',
        'contact_index_index',
        'sales_order_view',
    ];

    private const FIXTURE = __DIR__ . '/_files/stock-layout-drops-fixture';

    public function testEveryDroppedStockInstructionIsAllowlisted(): void
    {
        $dropped = $this->droppedInstructions(self::THEME, self::VENDOR, self::HANDLES);
        /** @var array<string, string> $allowed */
        $allowed = require __DIR__ . '/_files/stock-layout-drops.php';

        $new = array_diff_key($dropped, $allowed);
        $stale = array_diff_key($allowed, $dropped);

        $this->assertSame(
            [],
            array_keys($new),
            "The layout strip drops these stock instructions from blocks the theme re-adds.\n"
            . "Re-add each in the theme's layout, or allowlist it with the reason in _files/stock-layout-drops.php."
        );
        $this->assertSame(
            [],
            array_keys($stale),
            'These allowlist entries no longer match a dropped instruction; remove them.'
        );
    }

    public function testEveryHandleHasStockLayoutToCompare(): void
    {
        foreach (self::HANDLES as $handle) {
            $this->assertNotSame([], $this->coreLayoutFiles(self::VENDOR, $handle), "no core layout file for $handle in the harness");
        }
    }

    public function testArgumentReaddedOnAnotherHandleDoesNotMaskADrop(): void
    {
        $dropped = $this->droppedInstructions(
            self::FIXTURE . '/theme',
            self::FIXTURE . '/vendor',
            ['catalog_category_view', 'catalog_product_view', 'customer_account_index'],
        );

        $this->assertSame(
            [
                'Fixture_Module/catalog_product_view.xml: page.main.title argument css_class' => true,
            ],
            $dropped,
        );
    }

    /**
     * Instructions the strip removes from core files and the theme does not put back.
     *
     * @param string $theme theme package root
     * @param string $vendor vendor directory holding the core modules
     * @param list<string> $handles handles to check
     * @return array<string, true> keyed `<Module>/<file>: <block> <action|argument> <name>`
     */
    private function droppedInstructions(string $theme, string $vendor, array $handles): array
    {
        [$declared, $readdedPerHandle, $themeUpdates] = $this->themeLayout($theme);
        $stripper = new LayoutXmlStripper();
        $dropped = [];

        foreach ($handles as $handle) {
            $readded = [];
            foreach ($this->pageHandles($vendor, $handle, $themeUpdates) as $pageHandle) {
                foreach ($readdedPerHandle[$pageHandle] ?? [] as $block => $names) {
                    $readded[$block] = array_merge($readded[$block] ?? [], $names);
                }
            }

            foreach ($this->coreLayoutFiles($vendor, $handle) as $module => $file) {
                $source = $this->load($file);
                $stripped = simplexml_load_string($stripper->strip((string) file_get_contents($file), [], new ElementIndex()));
                $this->assertNotFalse($stripped, "$file must strip to valid XML");
                $kept = $this->instructions($stripped);

                foreach ($this->instructions($source) as $block => $names) {
                    if (!isset($declared[$block])) {
                        continue;
                    }
                    foreach (array_diff($names, $kept[$block] ?? [], $readded[$block] ?? []) as $name) {
                        $dropped[sprintf('%s/%s: %s %s', $module, basename($file), $block, $name)] = true;
                    }
                }
            }
        }
        ksort($dropped);

        return $dropped;
    }

    /**
     * Block names the theme declares anywhere, the instructions it gives each block per handle
     * (including arguments on its own `<block>` declarations), and the handles each theme
     * handle pulls in.
     *
     * @param string $theme theme package root
     * @return array{array<string, true>, array<string, array<string, list<string>>>, array<string, list<string>>}
     */
    private function themeLayout(string $theme): array
    {
        $files = glob($theme . '/*/layout/*.xml') ?: [];
        $this->assertNotSame([], $files, 'no theme layout files found');

        $declared = [];
        $readded = [];
        $updates = [];
        foreach ($files as $file) {
            $handle = basename($file, '.xml');
            $xml = $this->load($file);
            foreach ($xml->xpath('//block[@name]') ?: [] as $block) {
                $declared[(string) $block['name']] = true;
            }
            foreach ($this->instructions($xml) as $block => $names) {
                $readded[$handle][$block] = array_merge($readded[$handle][$block] ?? [], $names);
            }
            foreach ($xml->xpath('//block[@name]/arguments/argument[@name]') ?: [] as $argument) {
                $readded[$handle][$this->owner($argument)][] = 'argument ' . $argument['name'];
            }
            $updates[$handle] = array_merge($updates[$handle] ?? [], $this->updates($xml));
        }

        return [$declared, $readded, $updates];
    }

    /**
     * The handle, `default`, and every handle they pull in through `<update>` in core or
     * theme layout: the handles whose theme instructions reach the page.
     *
     * @param string $vendor vendor directory holding the core modules
     * @param string $handle page handle
     * @param array<string, list<string>> $themeUpdates handles each theme handle pulls in
     * @return list<string>
     */
    private function pageHandles(string $vendor, string $handle, array $themeUpdates): array
    {
        $seen = [];
        $queue = ['default', $handle];
        while (($current = array_shift($queue)) !== null) {
            if (isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;
            $queue = array_merge($queue, $themeUpdates[$current] ?? []);
            foreach ($this->coreLayoutFiles($vendor, $current) as $file) {
                $queue = array_merge($queue, $this->updates($this->load($file)));
            }
        }

        return array_keys($seen);
    }

    /**
     * @return list<string> handles a layout file pulls in through `<update handle>`
     */
    private function updates(\SimpleXMLElement $xml): array
    {
        return array_map('strval', $xml->xpath('//update/@handle') ?: []);
    }

    /**
     * `<action>` methods and `<referenceBlock>` arguments per owning block. Arguments of a
     * `<block>` are left out: the theme declares its own block with its own arguments.
     *
     * @return array<string, list<string>> e.g. ['search.result' => ['action setListOrders']]
     */
    private function instructions(\SimpleXMLElement $xml): array
    {
        $found = [];
        foreach ($xml->xpath('//action[@method]') ?: [] as $action) {
            $found[$this->owner($action)][] = 'action ' . $action['method'];
        }
        foreach ($xml->xpath('//referenceBlock/arguments/argument[@name]') ?: [] as $argument) {
            $found[$this->owner($argument)][] = 'argument ' . $argument['name'];
        }

        return $found;
    }

    private function owner(\SimpleXMLElement $node): string
    {
        $owner = $node->xpath('ancestor::*[self::block or self::referenceBlock][1]');

        return $owner ? (string) $owner[0]['name'] : '';
    }

    /**
     * @param string $vendor vendor directory holding the core modules
     * @param string $handle layout handle
     * @return array<string, string> module name => core layout file for the handle
     */
    private function coreLayoutFiles(string $vendor, string $handle): array
    {
        $files = [];
        foreach (glob($vendor . "/{mage-os,magento}/module-*/view/frontend/layout/$handle.xml", GLOB_BRACE) ?: [] as $file) {
            $moduleXml = $this->load(dirname($file, 4) . '/etc/module.xml');
            $files[(string) $moduleXml->module['name']] = $file;
        }
        ksort($files);

        return $files;
    }

    private function load(string $file): \SimpleXMLElement
    {
        $xml = simplexml_load_file($file);
        $this->assertNotFalse($xml, "$file must parse");

        return $xml;
    }
}
