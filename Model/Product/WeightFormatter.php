<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Product;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * A product weight as display text in the store's weight unit (general/locale/weight_unit).
 *
 * Magento stores weight as a bare decimal in that unit. Kilograms read as grams below one kilogram
 * ("231 g") and as kilograms from there on ("1.2 kg"); pounds read as "1.5 lb".
 */
class WeightFormatter
{
    private const XML_WEIGHT_UNIT = 'general/locale/weight_unit';
    private const UNIT_POUNDS = 'lbs';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @param mixed $weight The raw product weight
     * @return string Empty when the weight is missing, not a number or not above zero
     */
    public function format(mixed $weight): string
    {
        if (!is_numeric($weight) || (float) $weight <= 0) {
            return '';
        }
        $weight = (float) $weight;
        $unit = (string) $this->scopeConfig->getValue(self::XML_WEIGHT_UNIT, ScopeInterface::SCOPE_STORE);

        if ($unit === self::UNIT_POUNDS) {
            return $this->trim($weight) . ' lb';
        }

        $grams = max(1, (int) round($weight * 1000));

        return $grams < 1000 ? $grams . ' g' : $this->trim($weight) . ' kg';
    }

    /**
     * Up to two decimals, without trailing zeros.
     *
     * @param float $value
     * @return string
     */
    private function trim(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
