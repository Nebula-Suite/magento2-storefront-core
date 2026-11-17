<?php

declare(strict_types=1);

namespace Nebula\NftCore\Plugin\Catalog;

use Magento\Catalog\Model\Config;
use Nebula\NftCore\ViewModel\CardFields;

/**
 * Select the product card's brand, chip and size attributes on every listing collection.
 *
 * Category and search listings, catalog widgets and the related, upsell and cross-sell rows all
 * select Config::getProductAttributes(), so adding the card's codes here loads them in the same
 * query instead of once per card.
 */
class CardFieldAttributes
{
    public function __construct(
        private readonly CardFields $cardFields
    ) {
    }

    /**
     * @param Config $subject
     * @param string[] $result
     * @return string[]
     */
    public function afterGetProductAttributes(Config $subject, array $result): array
    {
        $codes = $this->cardFields->attributeCodes();

        return $codes === [] ? $result : array_values(array_unique(array_merge($result, $codes)));
    }
}
