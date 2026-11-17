<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Model\Config\Source\Skin;
use Nebula\NftCore\Model\Skin\OptionList;
use Nebula\NftCore\Model\Skin\Registry;
use PHPUnit\Framework\TestCase;

/**
 * The skin picker keeps base skins and seasonal skins apart, and stays flat while no seasonal skin exists.
 */
class SkinOptionListTest extends TestCase
{
    public function testWithoutSeasonalSkinsTheRowsStayFlat(): void
    {
        $options = (new OptionList($this->registry([
            ['key' => 'default', 'label' => 'Default'],
            ['key' => 'track', 'label' => 'Track', 'kind' => 'base'],
        ])))->toOptionArray();

        self::assertSame([['value' => 'default', 'label' => 'Default'], ['value' => 'track', 'label' => 'Track']], $options);
    }

    public function testSeasonalSkinsGetTheirOwnGroupOrderedByTheirBase(): void
    {
        $options = (new OptionList($this->registry([
            ['key' => 'beauty', 'label' => 'Beauty', 'kind' => 'base'],
            ['key' => 'track', 'label' => 'Track', 'kind' => 'base'],
            ['key' => 'track-christmas', 'label' => 'Track Christmas', 'kind' => 'seasonal', 'base' => 'track'],
            ['key' => 'beauty-spring', 'label' => 'Beauty Spring', 'kind' => 'seasonal', 'base' => 'beauty'],
            ['key' => 'loose', 'label' => 'Loose', 'kind' => 'seasonal', 'base' => 'gone'],
        ])))->toOptionArray();

        self::assertSame(['Skins', 'Seasonal and campaign skins'], array_column($options, 'label'));
        self::assertSame(['beauty', 'track'], array_column($options[0]['value'], 'value'));
        self::assertSame(['beauty-spring', 'track-christmas', 'loose'], array_column($options[1]['value'], 'value'));
    }

    public function testOnlySeasonalSkinsLeaveNoEmptyBaseGroup(): void
    {
        $options = (new OptionList($this->registry([
            ['key' => 'winter', 'label' => 'Winter', 'kind' => 'seasonal'],
        ])))->toOptionArray();

        self::assertSame(['Seasonal and campaign skins'], array_column($options, 'label'));
    }

    public function testTheConfigSourceKeepsTheShippedDefaultFirst(): void
    {
        $registry = $this->registry([['key' => 'track', 'label' => 'Track']]);
        $options = (new Skin($registry, new OptionList($registry)))->toOptionArray();

        self::assertSame(['', 'track'], array_column($options, 'value'));
    }

    /**
     * @param list<array<string, mixed>> $manifests
     * @return Registry
     */
    private function registry(array $manifests): Registry
    {
        $registry = $this->createStub(Registry::class);
        $registry->method('all')->willReturn($manifests);

        return $registry;
    }
}
