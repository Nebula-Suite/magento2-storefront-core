<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\LayoutStrip\Model\ElementIndex;
use Nebula\LayoutStrip\Model\LayoutXmlStripper;
use Nebula\LayoutStrip\Model\StripRules;
use PHPUnit\Framework\TestCase;

/**
 * Blocks that code looks up by name must still exist after the layout strip.
 *
 * A by-name lookup that finds nothing returns an empty string, so the page renders without
 * the output and nothing errors. The clean-room strip (#754) dropped
 * `product.price.render.default` from `Magento_Catalog`'s base `default.xml`, and no NFT shop
 * showed a price until #812. StockLayoutDropsTest cannot see that shape: it checks instructions
 * on blocks the theme declares, and reads frontend files only.
 *
 * Lookups come from two places: literal `getBlock('...')` calls in the theme's templates and
 * in nft-core and nft-pro, and `_files/named-block-lookups.php` for the ones core makes. Each
 * must be declared by the theme or survive the strip of some module layout file, base area
 * included, under the StripRules every package in this repo declares.
 */
final class NamedBlockLookupsTest extends TestCase
{
    private const PACKAGES = __DIR__ . '/../../..';

    private const THEME = self::PACKAGES . '/magento2-theme-frontend-nft';

    private const VENDOR = self::PACKAGES . '/../vendor';

    public function testEveryLookedUpBlockSurvivesTheStrip(): void
    {
        $declared = $this->themeBlocks() + $this->survivingModuleBlocks($this->rules());

        $missing = array_diff_key($this->lookups(), $declared);

        $this->assertSame(
            [],
            $missing,
            "Code looks these blocks up by name, and neither the theme nor the stripped module layout declares them.\n"
            . 'Keep the block through StripRules keptBlocks in the owning package, or declare it in the theme.'
        );
    }

    public function testCorePriceRenderersPassThroughUntouched(): void
    {
        $rules = $this->rules();
        $files = $this->moduleLayoutFiles('catalog_product_prices.xml');
        $this->assertNotSame([], $files, 'no catalog_product_prices.xml in the harness');

        $stripped = [];
        foreach (array_keys($files) as $module) {
            if (!$rules->isExcluded($module, 'catalog_product_prices.xml')) {
                $stripped[] = $module;
            }
        }

        $this->assertSame(
            [],
            $stripped,
            'These price renderer pools would lose their referenceBlock arguments to the strip; exclude the file.'
        );
    }

    public function testEmailLayoutsPassThroughUntouched(): void
    {
        $rules = $this->rules();
        $files = [];
        foreach ($this->moduleLayoutFiles('*email*.xml') as $module => $paths) {
            foreach ($paths as $path) {
                $files[] = [$module, basename($path)];
            }
        }
        $this->assertNotSame([], $files, 'no email layout files in the harness');

        $stripped = [];
        foreach ($files as [$module, $name]) {
            if (!$rules->isExcluded($module, $name)) {
                $stripped[] = "$module/$name";
            }
        }

        $this->assertSame(
            [],
            $stripped,
            'Emails render these handles outside the storefront page; the strip would empty their blocks. Exclude the file.'
        );
    }

    public function testTheLookupScanFindsTheThemesOwnLookups(): void
    {
        $this->assertArrayHasKey('product.info', $this->lookups());
    }

    /**
     * Block names looked up literally in NFT code, plus the core lookups listed with their reason.
     *
     * @return array<string, string> block name => where it is looked up
     */
    private function lookups(): array
    {
        /** @var array<string, string> $lookups */
        $lookups = require __DIR__ . '/_files/named-block-lookups.php';
        $sources = array_merge(
            $this->files(self::THEME, '/\.phtml$/'),
            $this->files(self::PACKAGES . '/magento2-nft-core', '/\.(php|phtml)$/'),
            $this->files(self::PACKAGES . '/magento2-nft-pro', '/\.(php|phtml)$/'),
        );
        foreach ($sources as $file) {
            if (str_contains($file, '/Test/') || str_contains($file, '/node_modules/')) {
                continue;
            }
            preg_match_all("/getBlock\\(\\s*'([\\w.\\-]+)'\\s*\\)/", (string) file_get_contents($file), $matches);
            foreach ($matches[1] as $name) {
                $lookups[$name] ??= basename($file);
            }
        }
        ksort($lookups);

        return $lookups;
    }

    /**
     * @return array<string, true> block names the theme declares in any layout file
     */
    private function themeBlocks(): array
    {
        $names = [];
        foreach (glob(self::THEME . '/*/layout/*.xml') ?: [] as $file) {
            foreach ($this->load($file)->xpath('//block[@name]') ?: [] as $block) {
                $names[(string) $block['name']] = true;
            }
        }

        return $names;
    }

    /**
     * Block names left in core and repo module layout files after the strip.
     *
     * @param StripRules $rules
     * @return array<string, true>
     */
    private function survivingModuleBlocks(StripRules $rules): array
    {
        $stripper = new LayoutXmlStripper();
        $names = [];
        foreach ($this->moduleLayoutFiles() as $module => $files) {
            foreach ($files as $file) {
                $name = basename($file);
                $source = (string) file_get_contents($file);
                if (!$rules->isExcluded($module, $name)) {
                    $source = $stripper->strip($source, $rules->getKeptBlocks($module, $name), new ElementIndex());
                }
                $xml = simplexml_load_string($source);
                $this->assertNotFalse($xml, "$file must strip to valid XML");
                foreach ($xml->xpath('//block[@name]') ?: [] as $block) {
                    $names[(string) $block['name']] = true;
                }
            }
        }

        return $names;
    }

    /**
     * Base and frontend module layout files in the harness vendor and in this repo's packages.
     *
     * @param string $fileName one file name, or every file when empty
     * @return array<string, list<string>> module name => layout files
     */
    private function moduleLayoutFiles(string $fileName = '*.xml'): array
    {
        $patterns = [
            self::VENDOR . "/{mage-os,magento}/module-*/view/{base,frontend}/layout/$fileName",
            self::PACKAGES . "/*/view/{base,frontend}/layout/$fileName",
        ];
        $found = [];
        foreach ($patterns as $pattern) {
            foreach (glob($pattern, GLOB_BRACE) ?: [] as $file) {
                $moduleXml = dirname($file, 4) . '/etc/module.xml';
                if (!is_file($moduleXml)) {
                    continue;
                }
                $found[(string) $this->load($moduleXml)->module['name']][] = $file;
            }
        }
        ksort($found);

        return $found;
    }

    /**
     * StripRules as the merged di.xml of every package in this repo configures it.
     *
     * @return StripRules
     */
    private function rules(): StripRules
    {
        $arguments = ['excludedFiles' => [], 'keptBlocks' => []];
        $files = glob(self::PACKAGES . '/*/etc/{,frontend/}di.xml', GLOB_BRACE) ?: [];
        foreach ($files as $file) {
            $types = $this->load($file)->xpath('//type[@name="Nebula\LayoutStrip\Model\StripRules"]/arguments/argument');
            foreach ($types ?: [] as $argument) {
                $name = (string) $argument['name'];
                if (isset($arguments[$name])) {
                    $arguments[$name] = array_replace_recursive($arguments[$name], $this->items($argument));
                }
            }
        }

        return new StripRules($arguments['excludedFiles'], $arguments['keptBlocks']);
    }

    /**
     * @param \SimpleXMLElement $node an argument or array item
     * @return array<string, mixed>
     */
    private function items(\SimpleXMLElement $node): array
    {
        $result = [];
        foreach ($node->item as $item) {
            $key = (string) $item['name'];
            $result[$key] = (string) $item->attributes('xsi', true)['type'] === 'array'
                ? $this->items($item)
                : trim((string) $item) === 'true';
        }

        return $result;
    }

    /**
     * @param string $root
     * @param string $pattern regex on the path
     * @return list<string>
     */
    private function files(string $root, string $pattern): array
    {
        $found = [];
        $root = (string) realpath($root);
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (preg_match($pattern, $file->getPathname())) {
                $found[] = $file->getPathname();
            }
        }

        return $found;
    }

    private function load(string $file): \SimpleXMLElement
    {
        $xml = simplexml_load_file($file);
        $this->assertNotFalse($xml, "$file must parse");

        return $xml;
    }
}
