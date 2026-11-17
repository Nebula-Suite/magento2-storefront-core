<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Product\WeightFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * WeightFormatter: the raw product weight as text in the store's weight unit.
 */
class WeightFormatterTest extends TestCase
{
    /**
     * @return array<string, array{0: mixed, 1: string, 2: string}>
     */
    public static function weights(): array
    {
        return [
            'kg under one reads as grams' => ['0.231000', 'kgs', '231 g'],
            'kg float noise rounds away' => [0.231, 'kgs', '231 g'],
            'kg under a gram stays visible' => ['0.0001', 'kgs', '1 g'],
            'kg rounds to a whole kilogram before the unit is picked' => ['0.9996', 'kgs', '1 kg'],
            'kg from one reads as kilograms' => ['1.2', 'kgs', '1.2 kg'],
            'kg trims trailing zeros' => ['2.000000', 'kgs', '2 kg'],
            'unset unit defaults to kilograms' => ['0.5', '', '500 g'],
            'pounds' => ['1.500000', 'lbs', '1.5 lb'],
            'pounds under one stay pounds' => ['0.25', 'lbs', '0.25 lb'],
            'zero' => ['0.000000', 'kgs', ''],
            'negative' => ['-1', 'kgs', ''],
            'empty' => ['', 'kgs', ''],
            'null' => [null, 'kgs', ''],
            'not a number' => ['heavy', 'kgs', ''],
        ];
    }

    /**
     * @param mixed $weight
     * @param string $unit
     * @param string $expected
     */
    #[DataProvider('weights')]
    public function testFormatsInTheStoreWeightUnit(mixed $weight, string $unit, string $expected): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path, string $scope): ?string => $path === 'general/locale/weight_unit'
                && $scope === ScopeInterface::SCOPE_STORE ? $unit : null
        );

        $this->assertSame($expected, (new WeightFormatter($scopeConfig))->format($weight));
    }
}
