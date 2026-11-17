<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Result\Page;
use Nebula\NftCore\Plugin\Result\NoindexNotFound;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A 404 page must never be indexable, whichever module renders it.
 */
class NoindexNotFoundTest extends TestCase
{
    /**
     * @return array<string, array{int|string, bool}>
     */
    public static function statuses(): array
    {
        return [
            '404 is noindexed' => [404, true],
            '404 as string is noindexed' => ['404', true],
            '200 is left alone' => [200, false],
            '301 is left alone' => [301, false],
            '500 is left alone' => [500, false],
        ];
    }

    #[DataProvider('statuses')]
    public function testStatusHeaderSetsRobotsOnlyFor404(int|string $status, bool $expectNoindex): void
    {
        $page = $this->createStub(Page::class);
        $pageConfig = $this->createMock(PageConfig::class);
        $pageConfig->expects($expectNoindex ? $this->once() : $this->never())
            ->method('setRobots')
            ->with('NOINDEX,FOLLOW');

        $plugin = new NoindexNotFound($pageConfig);

        $this->assertSame($page, $plugin->afterSetStatusHeader($page, $page, $status));
    }

    public function testResponseCodeSetsRobotsFor404(): void
    {
        $page = $this->createStub(Page::class);
        $pageConfig = $this->createMock(PageConfig::class);
        $pageConfig->expects($this->once())->method('setRobots')->with('NOINDEX,FOLLOW');

        $this->assertSame($page, (new NoindexNotFound($pageConfig))->afterSetHttpResponseCode($page, $page, 404));
    }
}
