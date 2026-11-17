<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\Model\Config\Source\SplitFormLayout as ShopSource;
use Nebula\NftCore\ViewModel\ContactLayout;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which contact page layout the store renders.
 *
 * Single is the default, so any value the resolver does not know (unset, empty, stale) must
 * land on single rather than a split page with no story panel.
 */
class ContactLayoutTest extends TestCase
{
    public function testSplitIsReadFromTheStoreSetting(): void
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->expects(self::once())->method('getValue')
            ->with(ContactLayout::XML_PATH, ScopeInterface::SCOPE_STORE)
            ->willReturn('split');

        self::assertTrue((new ContactLayout($config))->isSplit());
    }

    public function testSingleIsNotSplit(): void
    {
        self::assertSame('single', $this->resolver('single')->layout());
        self::assertFalse($this->resolver('single')->isSplit());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function unusableValues(): array
    {
        return ['unset' => [null], 'empty' => [''], 'unknown' => ['two-column']];
    }

    #[DataProvider('unusableValues')]
    public function testAnUnusableSettingFallsBackToSingle(mixed $value): void
    {
        self::assertSame('single', $this->resolver($value)->layout());
        self::assertFalse($this->resolver($value)->isSplit());
    }

    public function testTheAdminOptionsAreExactlyTheKnownKeys(): void
    {
        $values = array_column((new ShopSource())->toOptionArray(), 'value');

        self::assertSame(ContactLayout::KEYS, $values);
    }

    public function testTheShippedDefaultIsSingle(): void
    {
        $config = simplexml_load_file(dirname(__DIR__, 2) . '/etc/config.xml');

        self::assertSame('single', (string) $config->default->nebula_nft->contact->layout);
    }

    public function testUnsetCopyKeepsTheBuiltInHeadingAndButtonAndNoEyebrow(): void
    {
        $resolver = $this->resolver('  ');

        self::assertSame('', $resolver->eyebrow());
        self::assertSame('Contact Us', $resolver->heading());
        self::assertSame('Jot us a note and we’ll get back to you as quickly as possible.', $resolver->intro());
        self::assertSame('Submit', $resolver->buttonLabel());
    }

    public function testCopyIsReadPerSettingFromTheStoreView(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            [ContactLayout::XML_EYEBROW, ScopeInterface::SCOPE_STORE, null, ' A note to Nebula '],
            [ContactLayout::XML_HEADING, ScopeInterface::SCOPE_STORE, null, 'How can we help?'],
            [ContactLayout::XML_INTRO, ScopeInterface::SCOPE_STORE, null, ' Tell us what you need '],
            [ContactLayout::XML_BUTTON_LABEL, ScopeInterface::SCOPE_STORE, null, 'Send your message'],
        ]);
        $resolver = new ContactLayout($config);

        self::assertSame('A note to Nebula', $resolver->eyebrow());
        self::assertSame('How can we help?', $resolver->heading());
        self::assertSame('Tell us what you need', $resolver->intro());
        self::assertSame('Send your message', $resolver->buttonLabel());
    }

    public function testTheStoryBlockIsReadTrimmedFromTheStoreView(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            [ContactLayout::XML_STORY_BLOCK, ScopeInterface::SCOPE_STORE, null, ' about_us_story '],
        ]);

        self::assertSame('about_us_story', (new ContactLayout($config))->storyBlockId());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function unsetStoryBlocks(): array
    {
        return ['unset' => [null], 'empty' => [''], 'blank' => ['  ']];
    }

    #[DataProvider('unsetStoryBlocks')]
    public function testAnUnsetStoryBlockFallsBackToTheDefault(mixed $value): void
    {
        self::assertSame(ContactLayout::DEFAULT_STORY_BLOCK, $this->resolver($value)->storyBlockId());
    }

    public function testASharedIdentifierResolvesToItsBlockId(): void
    {
        self::assertSame('7', ContactLayout::blockReference('story|7'));
        self::assertSame('7', $this->resolver('story|7')->storyBlockId());
        self::assertSame('nft_contact_story', ContactLayout::blockReference('nft_contact_story'));
    }

    public function testTheShippedStoryBlockIsTheDefault(): void
    {
        $config = simplexml_load_file(dirname(__DIR__, 2) . '/etc/config.xml');

        self::assertSame(
            ContactLayout::DEFAULT_STORY_BLOCK,
            (string) $config->default->nebula_nft->contact->story_block
        );
    }

    private function resolver(mixed $value): ContactLayout
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn($value);

        return new ContactLayout($config);
    }
}
