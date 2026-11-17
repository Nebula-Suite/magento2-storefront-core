<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\ViewModel\NewsletterBand;
use PHPUnit\Framework\TestCase;

/**
 * The newsletter band above the footer: off unless the store turns it on, copy read per store.
 *
 * An unset copy value must come back as '' so the template's translated default shows instead.
 */
class NewsletterBandTest extends TestCase
{
    public function testEnabledIsReadFromTheStoreFlag(): void
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->expects(self::once())->method('isSetFlag')
            ->with(NewsletterBand::XML_ENABLED, ScopeInterface::SCOPE_STORE)
            ->willReturn(true);

        self::assertTrue((new NewsletterBand($config))->isEnabled());
    }

    public function testOffWhenTheFlagIsNotSet(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturn(false);

        self::assertFalse((new NewsletterBand($config))->isEnabled());
    }

    public function testCopyIsTrimmedPerStore(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            [NewsletterBand::XML_EYEBROW, ScopeInterface::SCOPE_STORE, null, ' The edit '],
            [NewsletterBand::XML_HEADING, ScopeInterface::SCOPE_STORE, null, 'Join us'],
            [NewsletterBand::XML_TEXT, ScopeInterface::SCOPE_STORE, null, 'News first.'],
            [NewsletterBand::XML_CONSENT, ScopeInterface::SCOPE_STORE, null, 'See our <a href="/privacy">policy</a>.'],
            [NewsletterBand::XML_BUTTON_TEXT, ScopeInterface::SCOPE_STORE, null, ' Sign me up '],
            [NewsletterBand::XML_PLACEHOLDER, ScopeInterface::SCOPE_STORE, null, 'Your email address'],
        ]);
        $band = new NewsletterBand($config);

        self::assertSame('The edit', $band->eyebrow());
        self::assertSame('Join us', $band->heading());
        self::assertSame('News first.', $band->text());
        self::assertSame('See our <a href="/privacy">policy</a>.', $band->consent());
        self::assertSame('Sign me up', $band->buttonText());
        self::assertSame('Your email address', $band->placeholder());
    }

    public function testUnsetCopyIsEmpty(): void
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturn(null);
        $band = new NewsletterBand($config);

        self::assertSame('', $band->eyebrow());
        self::assertSame('', $band->heading());
        self::assertSame('', $band->text());
        self::assertSame('', $band->consent());
        self::assertSame('', $band->buttonText());
        self::assertSame('', $band->placeholder());
    }
}
