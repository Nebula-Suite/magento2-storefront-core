<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Product;

use Magento\Catalog\Model\Product;

/**
 * Why a product that is not salable cannot be ordered, when the reason is not stock: prices hidden for guests,
 * quote only, price on request. Modules register one in the `providers` argument of NotSalableReasons; the
 * PDP and the product card then show its text instead of "Out of stock".
 *
 * Full page cache: the PDP and category pages are cached once per HTTP context vary string, which carries the
 * customer group and the logged in state. A provider that decides on those two only is safe. A provider that
 * decides on anything else (a cookie, a session value, a customer attribute) must add its own value to
 * `Magento\Framework\App\Http\Context`, or one visitor's reason is served to everyone.
 */
interface NotSalableReasonProviderInterface
{
    /** Shown like the stock message. */
    public const VARIANT_ALERT = 'alert';

    /** A neutral hint, such as "Log in for prices and ordering". */
    public const VARIANT_NOTICE = 'notice';

    /**
     * The reason this not salable product cannot be ordered, or null to leave it to the next provider.
     *
     * `text` is shown as is; with a `url` the text links there. `variant` is one of the VARIANT constants.
     *
     * @param Product $product
     * @return array{text: string, url: string, variant: string}|null
     */
    public function reasonFor(Product $product): ?array;

    /**
     * A cache key part that changes whenever the reason this provider gives changes for any product.
     * Empty when the product's cache tags and the customer group already cover it.
     *
     * @return string
     */
    public function cacheKey(): string;
}
