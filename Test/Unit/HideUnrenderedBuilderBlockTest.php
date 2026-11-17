<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Cms\Block\Block;
use Magento\Cms\Block\Page;
use Magento\Cms\Block\Widget\Block as WidgetBlock;
use Nebula\NftCore\Plugin\Cms\HideUnrenderedBuilderBlock;
use PHPUnit\Framework\TestCase;

/**
 * A static block holding a builder tree must not print its JSON when nothing renders it.
 */
class HideUnrenderedBuilderBlockTest extends TestCase
{
    private const BUILDER = '{"_nebula":"content","schema":1,"tree":[{"uid":"a","type":"row","data":{},"children":[]}]}';

    public function testDropsRawBuilderJson(): void
    {
        self::assertSame('', $this->filter(self::BUILDER));
    }

    public function testKeepsRenderedHtml(): void
    {
        $html = '<div class="row">Hello</div>';

        self::assertSame($html, $this->filter($html));
    }

    public function testKeepsEmptyOutput(): void
    {
        self::assertSame('', $this->filter(''));
    }

    public function testDropsRawBuilderJsonOnCmsPage(): void
    {
        $plugin = new HideUnrenderedBuilderBlock();

        self::assertSame('', $plugin->afterToHtml($this->createMock(Page::class), self::BUILDER));
        self::assertSame('<p>Hi</p>', $plugin->afterToHtml($this->createMock(Page::class), '<p>Hi</p>'));
    }

    public function testDropsRawBuilderJsonOnWidgetBlock(): void
    {
        $plugin = new HideUnrenderedBuilderBlock();

        self::assertSame('', $plugin->afterToHtml($this->createMock(WidgetBlock::class), self::BUILDER));
        self::assertSame('<p>Hi</p>', $plugin->afterToHtml($this->createMock(WidgetBlock::class), '<p>Hi</p>'));
    }

    public function testWidgetBlockIsRegisteredForTheGuard(): void
    {
        $di = simplexml_load_file(dirname(__DIR__, 2) . '/etc/frontend/di.xml');
        $types = $di->xpath(
            '//type[@name="Magento\\Cms\\Block\\Widget\\Block"]'
            . '/plugin[@type="Nebula\\NftCore\\Plugin\\Cms\\HideUnrenderedBuilderBlock"]'
        );

        self::assertCount(1, $types);
    }

    private function filter(string $html): string
    {
        return (new HideUnrenderedBuilderBlock())->afterToHtml($this->createMock(Block::class), $html);
    }
}
