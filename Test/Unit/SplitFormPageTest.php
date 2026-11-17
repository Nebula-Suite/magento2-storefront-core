<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\ViewModel\SplitFormPage;
use PHPUnit\Framework\TestCase;

/**
 * Create Account and Forgot Password share the contact page's split: each reads its own config
 * group, and a page that is not split never renders its story block.
 */
class SplitFormPageTest extends TestCase
{
    public function testEachPageReadsItsOwnGroup(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            ['nebula_nft/register/layout', ScopeInterface::SCOPE_STORE, null, 'split'],
            ['nebula_nft/register/story_block', ScopeInterface::SCOPE_STORE, null, ' signup_perks '],
        ]);
        $register = new SplitFormPage($config, 'register', 'nft_register_story');
        $forgot = new SplitFormPage($config, 'forgot_password', 'nft_forgot_password_story');

        self::assertTrue($register->isSplit());
        self::assertSame('signup_perks', $register->storyBlockId());
        self::assertFalse($forgot->isSplit());
        self::assertSame('nft_forgot_password_story', $forgot->storyBlockId());
    }

    public function testASharedIdentifierResolvesToItsBlockId(): void
    {
        self::assertSame('12', $this->page('split', 'perks|12')->storyBlockId());
    }

    public function testASplitPageRendersTheChosenStoryBlock(): void
    {
        $story = $this->createMock(AbstractBlock::class);
        $story->expects(self::once())->method('setData')->with('block_id', 'signup_perks');
        $form = $this->createStub(AbstractBlock::class);
        $form->method('getChildBlock')->willReturn($story);
        $form->method('getChildHtml')->willReturn("  <p>Perks</p>\n");

        self::assertSame('<p>Perks</p>', $this->page('split', 'signup_perks')->story($form));
    }

    public function testASinglePageNeverTouchesTheStoryBlock(): void
    {
        $form = $this->createMock(AbstractBlock::class);
        $form->expects(self::never())->method('getChildBlock');
        $form->expects(self::never())->method('getChildHtml');

        self::assertSame('', $this->page('single', 'signup_perks')->story($form));
        self::assertSame('', $this->page('two-column', 'signup_perks')->story($form));
    }

    public function testAMissingStoryChildRendersNothing(): void
    {
        $form = $this->createStub(AbstractBlock::class);
        $form->method('getChildBlock')->willReturn(false);

        self::assertSame('', $this->page('split', '')->story($form));
    }

    public function testTheShippedDefaultsAreSingleWithTheirOwnStoryBlock(): void
    {
        $config = simplexml_load_file(dirname(__DIR__, 2) . '/etc/config.xml');

        foreach (['register' => 'nft_register_story', 'forgot_password' => 'nft_forgot_password_story'] as $group => $block) {
            self::assertSame('single', (string) $config->default->nebula_nft->{$group}->layout);
            self::assertSame($block, (string) $config->default->nebula_nft->{$group}->story_block);
        }
    }

    private function page(string $layout, string $storyBlock): SplitFormPage
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            ['nebula_nft/register/layout', ScopeInterface::SCOPE_STORE, null, $layout],
            ['nebula_nft/register/story_block', ScopeInterface::SCOPE_STORE, null, $storyBlock],
        ]);

        return new SplitFormPage($config, 'register', 'nft_register_story');
    }
}
