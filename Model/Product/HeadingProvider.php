<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Product;

use Magento\Catalog\Model\Product;

/**
 * The Free heading: the brand line as the eyebrow, no category eyebrow, no badge and no configured key
 * facts, so the product page keeps its built-in facts.
 */
class HeadingProvider implements HeadingProviderInterface
{
    /**
     * @inheritDoc
     */
    public function showsBrand(): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    public function categoryEyebrow(Product $product): ?array
    {
        return null;
    }

    /**
     * @inheritDoc
     */
    public function badge(Product $product): string
    {
        return '';
    }

    /**
     * @inheritDoc
     */
    public function hasConfiguredFacts(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function facts(Product $product): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function factsAsTiles(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function tileFacts(Product $product): array
    {
        return [];
    }
}
