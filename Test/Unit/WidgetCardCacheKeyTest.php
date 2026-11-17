<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\View\Element\AbstractBlock;
use Nebula\NftCore\Model\Card\CardLabelProviderInterface;
use Nebula\NftCore\Model\Card\CardLabels;
use Nebula\NftCore\Plugin\CatalogWidget\CardCacheKey;
use Nebula\NftCore\ViewModel\CardFields;
use PHPUnit\Framework\TestCase;

/**
 * The widget grid card renders the card fields and labels, so its 24h block cache must change with them.
 */
final class WidgetCardCacheKeyTest extends TestCase
{
    public function testTheFieldsAndLabelsKeyJoinsTheWidgetCacheKey(): void
    {
        $result = $this->plugin('acme,,s,b', 'badge-v1')->afterGetCacheKeyInfo($this->createStub(AbstractBlock::class), ['W', 1]);

        $this->assertSame(['W', 1, 'acme,,s,b|badge-v1'], $result);
    }

    public function testAChangedCardFieldGivesADifferentWidgetCacheKey(): void
    {
        $subject = $this->createStub(AbstractBlock::class);

        $this->assertNotSame(
            $this->plugin('a', 'l')->afterGetCacheKeyInfo($subject, ['W']),
            $this->plugin('b', 'l')->afterGetCacheKeyInfo($subject, ['W'])
        );
    }

    public function testAChangedLabelGivesADifferentWidgetCacheKey(): void
    {
        $subject = $this->createStub(AbstractBlock::class);

        $this->assertNotSame(
            $this->plugin('f', 'l1')->afterGetCacheKeyInfo($subject, ['W']),
            $this->plugin('f', 'l2')->afterGetCacheKeyInfo($subject, ['W'])
        );
    }

    private function plugin(string $fieldsKey, string $labelsKey): CardCacheKey
    {
        $fields = $this->createStub(CardFields::class);
        $fields->method('cacheKey')->willReturn($fieldsKey);
        $provider = $this->createStub(CardLabelProviderInterface::class);
        $provider->method('cacheKey')->willReturn($labelsKey);

        return new CardCacheKey($fields, new CardLabels(['p' => $provider]));
    }
}
