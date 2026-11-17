<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\ViewModel\AnnouncementBar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The announcement bar stays centered unless the store picks a side, so an untouched shop
 * renders the bar it always had.
 */
class AnnouncementBarTest extends TestCase
{
    /**
     * @return array<string, array{mixed, string, string, bool}>
     */
    public static function alignmentProvider(): array
    {
        return [
            'unset' => [null, AnnouncementBar::CENTER, '', false],
            'center' => ['center', AnnouncementBar::CENTER, '', false],
            'start' => ['start', AnnouncementBar::START, 'flex-start', false],
            'end' => ['end', AnnouncementBar::END, 'flex-end', false],
            'split' => ['split', AnnouncementBar::SPLIT, 'flex-end', true],
            'unknown' => ['left', AnnouncementBar::CENTER, '', false],
        ];
    }

    #[DataProvider('alignmentProvider')]
    public function testAlignmentIsReadPerStoreAndFallsBackToCenter(
        mixed $stored,
        string $alignment,
        string $justify,
        bool $split
    ): void {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('getValue')
            ->with(AnnouncementBar::XML_ALIGNMENT, ScopeInterface::SCOPE_STORE)
            ->willReturn($stored);
        $bar = new AnnouncementBar($config);

        self::assertSame($alignment, $bar->alignment());
        self::assertSame($justify, $bar->justifyContent());
        self::assertSame($split, $bar->isSplit());
    }
}
