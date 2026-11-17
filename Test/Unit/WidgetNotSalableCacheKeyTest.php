<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\View\Element\AbstractBlock;
use Nebula\NftCore\Model\Product\NotSalableReasonProviderInterface;
use Nebula\NftCore\Model\Product\NotSalableReasons;
use Nebula\NftCore\Plugin\CatalogWidget\NotSalableCacheKey;
use PHPUnit\Framework\TestCase;

/**
 * The widget grid card shows the not salable reason, so its 24h block cache must change with the providers.
 */
final class WidgetNotSalableCacheKeyTest extends TestCase
{
    public function testTheProviderKeyJoinsTheWidgetCacheKey(): void
    {
        $result = $this->plugin('quote-v2')->afterGetCacheKeyInfo($this->createStub(AbstractBlock::class), ['CATALOG_PRODUCTS_LIST_WIDGET', 1]);

        $this->assertSame(['CATALOG_PRODUCTS_LIST_WIDGET', 1, 'quote-v2'], $result);
    }

    public function testADifferentProviderKeyGivesADifferentWidgetCacheKey(): void
    {
        $subject = $this->createStub(AbstractBlock::class);

        $this->assertNotSame(
            $this->plugin('quote-v1')->afterGetCacheKeyInfo($subject, ['W']),
            $this->plugin('quote-v2')->afterGetCacheKeyInfo($subject, ['W'])
        );
    }

    public function testWithoutProvidersTheWidgetCacheKeyIsUntouched(): void
    {
        $this->assertSame(['W'], $this->plugin('')->afterGetCacheKeyInfo($this->createStub(AbstractBlock::class), ['W']));
    }

    private function plugin(string $providerKey): NotSalableCacheKey
    {
        $provider = $this->createStub(NotSalableReasonProviderInterface::class);
        $provider->method('cacheKey')->willReturn($providerKey);

        return new NotSalableCacheKey(new NotSalableReasons(['p' => $provider]));
    }
}
