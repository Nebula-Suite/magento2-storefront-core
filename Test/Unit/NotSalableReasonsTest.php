<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Catalog\Model\Product;
use Nebula\NftCore\Model\Product\NotSalableReasonProviderInterface;
use Nebula\NftCore\Model\Product\NotSalableReasons;
use PHPUnit\Framework\TestCase;

/**
 * Why a product cannot be ordered: the first provider with a reason wins, plain stock is the fallback.
 */
final class NotSalableReasonsTest extends TestCase
{
    public function testWithoutProvidersAProductOutOfStockKeepsTheStockMessage(): void
    {
        $this->assertNull((new NotSalableReasons())->forProduct($this->product(false)));
    }

    public function testASalableProductHasNoReasonWhateverTheProvidersSay(): void
    {
        $reasons = new NotSalableReasons(['login' => $this->provider($this->reason('Log in'))]);

        $this->assertNull($reasons->forProduct($this->product(true)));
    }

    public function testTheFirstProviderWithAReasonWins(): void
    {
        $reasons = new NotSalableReasons([
            'none' => $this->provider(null),
            'login' => $this->provider($this->reason('Log in for prices', '/customer/account/login/')),
            'quote' => $this->provider($this->reason('Request a quote')),
        ]);

        $this->assertSame(
            ['text' => 'Log in for prices', 'url' => '/customer/account/login/', 'variant' => 'notice'],
            $reasons->forProduct($this->product(false))
        );
    }

    public function testAReasonWithoutTextFallsThroughToStock(): void
    {
        $reasons = new NotSalableReasons(['empty' => $this->provider($this->reason(''))]);

        $this->assertNull($reasons->forProduct($this->product(false)));
    }

    public function testTheCacheKeyJoinsTheProviderKeysThatHaveOne(): void
    {
        $reasons = new NotSalableReasons([
            'a' => $this->provider(null, 'guests-hidden'),
            'b' => $this->provider(null),
            'c' => $this->provider(null, 'quote-v2'),
        ]);

        $this->assertSame('guests-hidden,quote-v2', $reasons->cacheKey());
    }

    /**
     * @return array{text: string, url: string, variant: string}
     */
    private function reason(string $text, string $url = ''): array
    {
        return ['text' => $text, 'url' => $url, 'variant' => NotSalableReasonProviderInterface::VARIANT_NOTICE];
    }

    /**
     * @param array{text: string, url: string, variant: string}|null $reason
     */
    private function provider(?array $reason, string $key = ''): NotSalableReasonProviderInterface
    {
        $provider = $this->createStub(NotSalableReasonProviderInterface::class);
        $provider->method('reasonFor')->willReturn($reason);
        $provider->method('cacheKey')->willReturn($key);

        return $provider;
    }

    private function product(bool $salable): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('isSalable')->willReturn($salable);

        return $product;
    }
}
