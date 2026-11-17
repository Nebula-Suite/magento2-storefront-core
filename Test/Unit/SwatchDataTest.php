<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Eav\Model\Entity\Attribute\Source\AbstractSource;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Swatches\Helper\Data as SwatchHelper;
use Magento\Swatches\Helper\Media as SwatchMedia;
use Nebula\NftCore\Model\QtyLeft;
use Nebula\NftCore\ViewModel\SwatchData;
use PHPUnit\Framework\TestCase;

final class SwatchDataTest extends TestCase
{
    private const COLOR = 93;

    private const MEDIA = 'https://shop.test/media/attribute/swatch';

    public function testASoldOutColourKeepsItsColourSwatch(): void
    {
        $helper = $this->createMock(SwatchHelper::class);
        $helper->expects($this->once())
            ->method('getSwatchesByOptionsId')
            ->with(['50'])
            ->willReturn([50 => ['option_id' => '50', 'type' => '1', 'value' => '#000000']]);

        $attributes = $this->swatchData($helper)->build(
            $this->jsonConfig(),
            [self::COLOR => [
                '49' => ['type' => '1', 'value' => '#1857f7', 'label' => 'Blue'],
                'additional_data' => '{"swatch_input_type":"visual"}',
            ]]
        );

        $this->assertSame(
            [
                ['id' => '49', 'label' => 'Blue', 'swatchType' => 'color', 'swatchValue' => '#1857f7'],
                ['id' => '50', 'label' => 'Black', 'swatchType' => 'color', 'swatchValue' => '#000000'],
            ],
            $attributes[self::COLOR]['options']
        );
    }

    public function testASoldOutLookupAsksForTheWholeOptionSetSoLaterCardsHitCoresCache(): void
    {
        $helper = $this->createMock(SwatchHelper::class);
        $helper->expects($this->once())
            ->method('getSwatchesByOptionsId')
            ->with(['49', '50', '51'])
            ->willReturn([
                49 => ['option_id' => '49', 'type' => '1', 'value' => '#1857f7'],
                50 => ['option_id' => '50', 'type' => '1', 'value' => '#000000'],
                51 => ['option_id' => '51', 'type' => '1', 'value' => '#ff0000'],
            ]);

        $attributes = $this->swatchData($helper, null, $this->eavConfig(['49', '50', '51']))->build(
            $this->jsonConfig(),
            [self::COLOR => [
                '49' => ['type' => '1', 'value' => '#1857f7', 'label' => 'Blue'],
                'additional_data' => '{"swatch_input_type":"visual"}',
            ]]
        );

        $this->assertSame(
            ['id' => '50', 'label' => 'Black', 'swatchType' => 'color', 'swatchValue' => '#000000'],
            $attributes[self::COLOR]['options'][1]
        );
    }

    public function testADropdownAttributeLooksUpNoSwatches(): void
    {
        $helper = $this->createMock(SwatchHelper::class);
        $helper->expects($this->never())->method('getSwatchesByOptionsId');

        $attributes = $this->swatchData($helper)->build($this->jsonConfig(), []);

        $this->assertFalse($attributes[self::COLOR]['isSwatch']);
    }

    public function testAnInStockImageSwatchKeepsTheUrlCoreBuilt(): void
    {
        $helper = $this->createStub(SwatchHelper::class);
        $helper->method('getSwatchesByOptionsId')->willReturn([]);

        $attributes = $this->swatchData($helper, $this->swatchMedia())->build(
            $this->jsonConfig(),
            [self::COLOR => [
                '49' => [
                    'type' => '2',
                    'value' => self::MEDIA . '/swatch_image/30x20/b/l/blue.jpg',
                    'thumb' => self::MEDIA . '/swatch_thumb/110x90/b/l/blue.jpg',
                    'label' => 'Blue',
                ],
                '50' => ['type' => '1', 'value' => '#000000', 'label' => 'Black'],
                'additional_data' => '{"swatch_input_type":"visual"}',
            ]]
        );

        $this->assertSame(self::MEDIA . '/swatch_image/30x20/b/l/blue.jpg', $attributes[self::COLOR]['options'][0]['swatchValue']);
    }

    public function testASoldOutImageSwatchGetsAUrlFromItsStoredPath(): void
    {
        $helper = $this->createStub(SwatchHelper::class);
        $helper->method('getSwatchesByOptionsId')
            ->willReturn([50 => ['option_id' => '50', 'type' => '2', 'value' => '/b/l/black.jpg']]);

        $attributes = $this->swatchData($helper, $this->swatchMedia())->build(
            $this->jsonConfig(),
            [self::COLOR => [
                '49' => ['type' => '1', 'value' => '#1857f7', 'label' => 'Blue'],
                'additional_data' => '{"swatch_input_type":"visual"}',
            ]]
        );

        $this->assertSame(self::MEDIA . '/swatch_image/30x20/b/l/black.jpg', $attributes[self::COLOR]['options'][1]['swatchValue']);
    }

    /**
     * Media helper that builds URLs the way core's does, so a value that is already a URL doubles.
     *
     * @return SwatchMedia
     */
    private function swatchMedia(): SwatchMedia
    {
        $media = $this->createStub(SwatchMedia::class);
        $media->method('getSwatchAttributeImage')
            ->willReturnCallback(static fn (string $type, string $file): string => self::MEDIA . '/' . $type . '/30x20' . $file);

        return $media;
    }

    /**
     * EAV config whose attribute source lists the given option ids.
     *
     * @param string[] $optionIds
     * @return EavConfig
     */
    private function eavConfig(array $optionIds): EavConfig
    {
        $source = $this->createStub(AbstractSource::class);
        $source->method('getAllOptions')->willReturn(
            array_map(static fn (string $id): array => ['value' => $id, 'label' => $id], $optionIds)
        );
        $attribute = $this->createStub(AbstractAttribute::class);
        $attribute->method('usesSource')->willReturn(true);
        $attribute->method('getSource')->willReturn($source);
        $config = $this->createStub(EavConfig::class);
        $config->method('getAttribute')->willReturn($attribute);

        return $config;
    }

    /**
     * @return array<string, mixed> jsonConfig where option 50 has no allowed child
     */
    private function jsonConfig(): array
    {
        return ['attributes' => [self::COLOR => [
            'id' => (string) self::COLOR,
            'label' => 'Color',
            'options' => [
                ['id' => '49', 'label' => 'Blue', 'products' => ['1']],
                ['id' => '50', 'label' => 'Black', 'products' => []],
            ],
        ]]];
    }

    /**
     * @param SwatchHelper $helper
     * @param SwatchMedia|null $media
     * @param EavConfig|null $eavConfig
     * @return SwatchData
     */
    private function swatchData(SwatchHelper $helper, ?SwatchMedia $media = null, ?EavConfig $eavConfig = null): SwatchData
    {
        return new SwatchData(
            $media ?? $this->createStub(SwatchMedia::class),
            $this->createStub(QtyLeft::class),
            $this->createStub(ScopeConfigInterface::class),
            $helper,
            $eavConfig ?? $this->createStub(EavConfig::class)
        );
    }
}
