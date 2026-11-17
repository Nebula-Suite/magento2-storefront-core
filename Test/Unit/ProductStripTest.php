<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Framework\Locale\FormatInterface;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\PriceInfo\Base as PriceInfo;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\NftCore\ViewModel\ProductStrip;
use PHPUnit\Framework\TestCase;

/**
 * The recently viewed and recently compared records keep a price in the base currency.
 *
 * Magento's price amounts are already in the shopper's currency, and the record outlives that
 * choice in localStorage, so the view model divides the rate back out; the page showing the strip
 * multiplies its own rate in. The lowest and highest final price both come from the price info,
 * because a dynamic bundle's own final price is 0.
 */
class ProductStripTest extends TestCase
{
    public function testTheRecordKeepsTheLowestAndHighestPriceInTheBaseCurrency(): void
    {
        $record = $this->viewModel(2.0)->record($this->product('bundle', 122.0, 154.0), '/kit.html', '/kit.jpg');

        $this->assertSame(['type' => 'bundle', 'min' => 61.0, 'max' => 77.0], $record['amount']);
        $this->assertSame(7, $record['id']);
        $this->assertSame('Kit', $record['name']);
        $this->assertSame('/kit.html', $record['url']);
        $this->assertSame('/kit.jpg', $record['image']);
        $this->assertArrayNotHasKey('price', $record);
    }

    public function testAStoreWithoutARateKeepsTheAmountAsItIs(): void
    {
        $record = $this->viewModel(0.0)->record($this->product('simple', 9.5, 9.5), '/p', '/i');

        $this->assertSame(['type' => 'simple', 'min' => 9.5, 'max' => 9.5], $record['amount']);
    }

    public function testMoneyCarriesTheRateTheFormatAndTheLabels(): void
    {
        $money = $this->viewModel(1.415)->money();

        $this->assertSame(1.415, $money['rate']);
        $this->assertSame('$%s', $money['pattern']);
        $this->assertSame(['pattern' => '$%s', 'requiredPrecision' => 2], $money['priceFormat']);
        $this->assertSame(
            ['from' => 'From', 'to' => 'To', 'asLowAs' => 'As low as:', 'startingAt' => 'Starting at'],
            $money['labels']
        );
    }

    private function viewModel(float $rate): ProductStrip
    {
        $store = $this->createStub(Store::class);
        $store->method('getCurrentCurrencyRate')->willReturn($rate);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);
        $format = $this->createStub(FormatInterface::class);
        $format->method('getPriceFormat')->willReturn(['pattern' => '$%s', 'requiredPrecision' => 2]);

        return new ProductStrip($storeManager, $format);
    }

    private function product(string $type, float $min, float $max): Product
    {
        $amount = function (float $value): AmountInterface {
            $a = $this->createStub(AmountInterface::class);
            $a->method('getValue')->willReturn($value);

            return $a;
        };
        $final = $this->createStub(FinalPrice::class);
        $final->method('getMinimalPrice')->willReturn($amount($min));
        $final->method('getMaximalPrice')->willReturn($amount($max));
        $priceInfo = $this->createStub(PriceInfo::class);
        $priceInfo->method('getPrice')->willReturn($final);

        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn(7);
        $product->method('getName')->willReturn('Kit');
        $product->method('getTypeId')->willReturn($type);
        $product->method('getPriceInfo')->willReturn($priceInfo);

        return $product;
    }
}
