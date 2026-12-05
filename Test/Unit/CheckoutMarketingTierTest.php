<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Model\Edition\ProTier;
use PHPUnit\Framework\TestCase;

/**
 * Free admin hides the checkout marketing settings, so every field the Pro package declares must
 * be on the tier list or it would show on Free.
 */
final class CheckoutMarketingTierTest extends TestCase
{
    public function testEveryMarketingFieldOfProIsOnTheProTierList(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../../magento2-checkout-marketing/etc/adminhtml/system.xml');
        self::assertNotFalse($xml);
        $group = $xml->xpath('/config/system/section[@id="nebula_checkout"]/group[@id="marketing"]');
        self::assertNotEmpty($group);

        $paths = [];
        foreach ($group[0]->field as $field) {
            $paths[] = 'nebula_checkout/marketing/' . (string) $field['id'];
        }

        self::assertCount(18, $paths);
        self::assertSame([], array_values(array_diff($paths, ProTier::CONFIG_PATHS)));
    }

    public function testTheMarketingGroupIsLockedOnFreeWithStyleAsItsOnlyFreeField(): void
    {
        self::assertSame(['style'], ProTier::LOCKED_GROUPS['nebula_checkout/marketing']);
    }
}
