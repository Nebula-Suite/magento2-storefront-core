<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Free admin lists the checkout marketing settings as locked stubs. Each stub must mirror the Pro
 * field it stands in for, or the Pro field would not merge over it and a duplicate or a reordered
 * entry would show.
 */
final class CheckoutMarketingStubsTest extends TestCase
{
    private const PACKAGES = __DIR__ . '/../../..';

    private const STUB_XPATH = '/config/system/section[@id="nebula_checkout"]/group[@id="marketing"]';

    public function testEveryMarketingFieldHasAStubOfTheSameShape(): void
    {
        $stubs = $this->fields('magento2-nft-core');
        $real = $this->fields('magento2-checkout-marketing');

        self::assertCount(17, $real);
        self::assertSame(array_keys($real), array_keys($stubs));
        foreach ($real as $id => $field) {
            self::assertSame($field, $stubs[$id], $id);
        }
    }

    public function testEveryStubIsOnTheProTierList(): void
    {
        $paths = array_map(
            static fn (string $id): string => 'nebula_checkout/marketing/' . $id,
            array_keys($this->fields('magento2-nft-core'))
        );

        self::assertSame([], array_values(array_diff($paths, \Nebula\NftCore\Model\Edition\ProTier::CONFIG_PATHS)));
    }

    public function testStubsCarryOnlyALabelAndAreHiddenWithoutTheCheckout(): void
    {
        foreach ($this->group('magento2-nft-core')->field as $field) {
            $children = array_map(static fn (\SimpleXMLElement $c): string => $c->getName(), iterator_to_array($field->children(), false));

            self::assertSame(['label', 'if_module_enabled'], $children);
            self::assertSame('Nebula_Checkout', (string) $field->if_module_enabled);
        }
    }

    /**
     * @param string $package
     * @return array<string, array{type: string, sortOrder: string, label: string}> keyed by field id
     */
    private function fields(string $package): array
    {
        $fields = [];
        foreach ($this->group($package)->field as $field) {
            $fields[(string) $field['id']] = [
                'type' => (string) $field['type'],
                'sortOrder' => (string) $field['sortOrder'],
                'label' => (string) $field->label,
            ];
        }

        return $fields;
    }

    /**
     * @param string $package
     * @return \SimpleXMLElement
     */
    private function group(string $package): \SimpleXMLElement
    {
        $xml = simplexml_load_file(self::PACKAGES . '/' . $package . '/etc/adminhtml/system.xml');
        self::assertNotFalse($xml);
        $group = $xml->xpath(self::STUB_XPATH);
        self::assertNotEmpty($group);

        return $group[0];
    }
}
