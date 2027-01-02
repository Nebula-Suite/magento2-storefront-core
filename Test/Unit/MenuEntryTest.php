<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\Framework\Escaper;
use Magento\Framework\Filesystem;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\ZendEscaper;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\StorefrontCore\Model\MediaImageSize;
use Nebula\StorefrontCore\ViewModel\MenuEntry;
use PHPUnit\Framework\TestCase;

/**
 * The menu node markup every menu variant shares: a category node renders exactly as before, a
 * Menu Manager node adds its image and badge.
 */
final class MenuEntryTest extends TestCase
{
    private MenuEntry $entry;

    protected function setUp(): void
    {
        // Escaper asks the object manager for these two unless they are set.
        $escaper = new Escaper();
        (new \ReflectionProperty(Escaper::class, 'translateInline'))
            ->setValue($escaper, $this->createStub(InlineInterface::class));
        (new \ReflectionProperty(Escaper::class, 'escaper'))->setValue($escaper, new ZendEscaper());
        $this->entry = new MenuEntry($escaper, new MediaImageSize(
            $this->createStub(Filesystem::class),
            $this->createStub(StoreManagerInterface::class)
        ));
    }

    public function testACategoryNodeRendersAPlainLink(): void
    {
        $node = ['name' => 'Bags', 'url' => 'https://shop.test/bags'];

        $this->assertSame(
            '<a href="https://shop.test/bags" class="nft-nav-menu-link"><span>Bags</span></a>',
            $this->entry->link($node, 'nft-nav-menu-link')
        );
    }

    public function testAnImageAndBadgeLineUpWithTheLabel(): void
    {
        $node = ['name' => 'Bags', 'url' => '/bags', 'image' => '/media/bags.jpg', 'badge' => 'New'];
        $html = $this->entry->link($node, 'nft-mosaic-chip');

        $this->assertStringContainsString('class="nft-mosaic-chip&#x20;nft-menu-entry"', $html);
        $this->assertStringContainsString('<img class="nft-menu-thumb" src="/media/bags.jpg"', $html);
        $this->assertStringContainsString('<span class="nft-menu-badge">New</span>', $html);
        $this->assertStringNotContainsString('nft-menu-thumb', $this->entry->link($node, 'nft-nav-link', false));
    }

    public function testANodeWithoutATargetIsNotALink(): void
    {
        $parent = ['name' => 'Sale', 'url' => '', 'hasChildren' => true];

        $this->assertSame('<button type="button" class="nft-nav-link">', $this->entry->open($parent, 'nft-nav-link', true));
        $this->assertSame('</button>', $this->entry->close($parent, true));
        $this->assertSame('<span class="nft-nav-menu-link">', $this->entry->open($parent, 'nft-nav-menu-link'));
        $this->assertSame('</span>', $this->entry->close($parent));
    }

    public function testATargetLessButtonInvokesItsPopover(): void
    {
        $parent = ['name' => 'Sale', 'url' => '', 'hasChildren' => true];
        $linked = ['name' => 'Women', 'url' => 'https://example.com/women.html', 'hasChildren' => true];

        $this->assertSame(
            '<button type="button" class="nft-nav-link" popovertarget="nft-nav-panel-7" popovertargetaction="show">',
            $this->entry->open($parent, 'nft-nav-link', true, 'nft-nav-panel-7')
        );
        $this->assertStringNotContainsString('popovertarget', $this->entry->open($linked, 'nft-nav-link', true, 'nft-nav-panel-8'));
    }

    public function testANewWindowLinkCarriesRelAndTheAuthoredClass(): void
    {
        $node = ['name' => 'Blog', 'url' => 'https://blog.test', 'openInNew' => true, 'cssClass' => 'is-blog'];

        $this->assertSame(
            '<a href="https://blog.test" class="nft-nav-link is-blog" target="_blank" rel="noopener noreferrer">',
            $this->entry->open($node, 'nft-nav-link')
        );
    }

    public function testLabelAndBadgeAreEscaped(): void
    {
        $html = $this->entry->label(['label' => '<b>Bags</b>', 'name' => 'x', 'badge' => '"hot"']);

        $this->assertStringContainsString('&lt;b&gt;Bags&lt;/b&gt;', $html);
        $this->assertStringContainsString('&quot;hot&quot;', $html);
    }

    public function testACardWithoutAnImageKeepsAnEmptyFrame(): void
    {
        $html = $this->entry->card([
            'name' => 'Bags',
            'url' => '/bags',
            'children' => [['name' => 'Totes', 'url' => '/totes']],
        ]);

        $this->assertStringContainsString('<span class="nft-menu-card-media" aria-hidden="true"></span>', $html);
        $this->assertStringContainsString('<ul class="nft-menu-card-subs"><li><a href="/totes"', $html);
    }

    public function testMediaIsEmptyWithoutAnImage(): void
    {
        $this->assertSame('', $this->entry->media(['name' => 'Bags'], 'nft-menu-mega-media'));
    }
}
