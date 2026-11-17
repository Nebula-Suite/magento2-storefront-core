<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Card;

use Magento\Catalog\Model\Product;

/**
 * A source of the text lines on a product card: the brand above the name, the chips below it. Modules register
 * one in the `providers` argument of ViewModel\CardFields; Free registers none, so those lines stay empty.
 */
interface CardFieldProviderInterface
{
    public const BRAND = 'brand';
    public const CHIPS = 'chips';

    /** The fields a provider may fill; any other key it returns is ignored. */
    public const FIELDS = [self::BRAND, self::CHIPS];

    /**
     * The attribute codes this provider reads, for the listing collection to select. Only existing attributes.
     *
     * @return list<string>
     */
    public function attributeCodes(): array;

    /**
     * The fields this provider fills for one product; a field without a value may be left out.
     *
     * @param Product $product
     * @return array{brand?: string, chips?: list<array{code: string, label: string, value: string}>}
     */
    public function fieldsFor(Product $product): array;

    /**
     * A cache key part that changes whenever the fields this provider would fill change.
     *
     * @return string
     */
    public function cacheKey(): string;
}
