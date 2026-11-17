<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\Config\View;
use Magento\Framework\View\ConfigInterface;
use Magento\Framework\View\Element\Template\Context;
use Nebula\NftCore\Block\SwatchSize;
use PHPUnit\Framework\TestCase;

final class SwatchSizeTest extends TestCase
{
    public function testSwatchSizesComeFromTheThemesViewXml(): void
    {
        $block = $this->block([
            'swatch_image' => ['width' => '42', 'height' => '24'],
            'swatch_thumb' => ['width' => '96', 'height' => '72'],
        ]);

        $this->assertSame(
            ['--swatch-image-w' => '42px', '--swatch-image-h' => '24px', '--swatch-thumb-w' => '96px', '--swatch-thumb-h' => '72px'],
            $block->properties()
        );
    }

    public function testAnUndeclaredOrUnusableSizeFallsBackToCoresOwnValues(): void
    {
        $block = $this->block([
            'swatch_image' => ['width' => '0'],
        ]);

        $this->assertSame(
            ['--swatch-image-w' => '30px', '--swatch-image-h' => '20px', '--swatch-thumb-w' => '110px', '--swatch-thumb-h' => '90px'],
            $block->properties()
        );
    }

    /**
     * @param array<string, array<string, string>> $images Magento_Catalog image attributes by id
     * @return SwatchSize
     */
    private function block(array $images): SwatchSize
    {
        $view = $this->createStub(View::class);
        $view->method('getMediaAttributes')->willReturnCallback(
            static fn (string $module, string $type, string $id): array
                => $module === 'Magento_Catalog' && $type === 'images' ? ($images[$id] ?? []) : []
        );
        $viewConfig = $this->createStub(ConfigInterface::class);
        $viewConfig->method('getViewConfig')->willReturn($view);
        $context = $this->createStub(Context::class);
        $context->method('getViewConfig')->willReturn($viewConfig);

        return new SwatchSize($context);
    }
}
