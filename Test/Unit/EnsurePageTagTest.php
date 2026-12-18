<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use Magento\PageCache\Model\PageCacheTagsPreprocessorComposite;
use Nebula\StorefrontCore\Plugin\PageCache\EnsurePageTag;
use PHPUnit\Framework\TestCase;

/**
 * A page without identities must still be saved under a real tag, never under ''.
 */
final class EnsurePageTagTest extends TestCase
{
    private EnsurePageTag $plugin;

    private PageCacheTagsPreprocessorComposite $subject;

    protected function setUp(): void
    {
        $this->plugin = new EnsurePageTag();
        $this->subject = $this->createStub(PageCacheTagsPreprocessorComposite::class);
    }

    public function testEmptyTagListGetsThePageTag(): void
    {
        self::assertSame([EnsurePageTag::TAG], $this->plugin->afterProcess($this->subject, []));
    }

    public function testEmptyStringsAreDropped(): void
    {
        self::assertSame([EnsurePageTag::TAG], $this->plugin->afterProcess($this->subject, ['']));
        self::assertSame(['cms_p_1'], $this->plugin->afterProcess($this->subject, ['', 'cms_p_1']));
    }

    public function testRealTagsPassThroughUnchanged(): void
    {
        self::assertSame(['a', 'b'], $this->plugin->afterProcess($this->subject, ['a', 'b']));
    }
}
