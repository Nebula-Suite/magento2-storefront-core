<?php

declare(strict_types=1);

namespace Nebula\NftCore\ViewModel;

use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Formats monetary amounts in the active store currency, for templates that
 * render raw float amounts (cart, totals). Returns a plain formatted string
 * (no price container markup).
 */
class Price implements ArgumentInterface
{
    public function __construct(
        private readonly PriceCurrencyInterface $priceCurrency
    ) {
    }

    public function format(float $amount): string
    {
        return $this->priceCurrency->format($amount, false);
    }
}
