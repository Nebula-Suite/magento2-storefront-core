<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Framework\View\LayoutInterface;
use Nebula\NftCore\Model\Config\Source\HomeThemeSections as Source;
use Nebula\NftCore\Model\Edition;
use Nebula\NftCore\Model\Home\ThemeSections;
use Nebula\NftCore\Observer\HomeThemeSections;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Whether the home page keeps the theme's hero, features strip and promo.
 *
 * A builder made home page sat under the hard coded hero. The default mode drops the theme
 * sections only when the page holds a non-empty Nebula Content tree, so a classic HTML home
 * keeps them; the other two modes force either answer regardless of the content.
 */
class HomeThemeSectionsTest extends TestCase
{
    private const BUILDER = '{"_nebula":"content","schema":1,"tree":[{"uid":"a","type":"hero","data":{},"children":[]}]}';

    // ── builder content detection ──────────────────────────────────────────────────────────────

    public function testANonEmptyEnvelopeIsBuilderContent(): void
    {
        self::assertTrue(ThemeSections::isBuilderContent(self::BUILDER));
        self::assertTrue(ThemeSections::isBuilderContent("\n  " . self::BUILDER . "\n"));
    }

    /**
     * @return array<string, array{0: string|null}>
     */
    public static function notBuilderContent(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'html' => ['<p>{"_nebula":"content"}</p>'],
            'magento page builder' => ['<div data-content-type="row" data-appearance="contained"></div>'],
            'empty tree' => ['{"_nebula":"content","schema":1,"tree":[]}'],
            'no tree' => ['{"_nebula":"content","schema":1}'],
            'other marker' => ['{"_nebula":"settings","tree":[{"uid":"a"}]}'],
            'broken json' => ['{"_nebula":"content","tree":['],
        ];
    }

    #[DataProvider('notBuilderContent')]
    public function testAnythingElseIsNot(?string $content): void
    {
        self::assertFalse(ThemeSections::isBuilderContent($content));
    }

    // ── modes ──────────────────────────────────────────────────────────────────────────────────

    /**
     * @return array<string, array{0: mixed, 1: string, 2: bool}>
     */
    public static function modes(): array
    {
        return [
            'builder mode, builder page' => ['builder', self::BUILDER, false],
            'builder mode, html page' => ['builder', '<p>Welcome</p>', true],
            'show mode, builder page' => ['show', self::BUILDER, true],
            'hide mode, html page' => ['hide', '<p>Welcome</p>', false],
            'unset reads as builder mode' => [null, self::BUILDER, false],
            'unknown reads as builder mode' => ['sometimes', '<p>Welcome</p>', true],
        ];
    }

    #[DataProvider('modes')]
    public function testTheModeDecides(mixed $mode, string $content, bool $renders): void
    {
        self::assertSame($renders, $this->resolver($mode)->shouldRender($content));
    }

    public function testProOffersEveryModeOnce(): void
    {
        $values = array_column($this->source(true)->toOptionArray(), 'value');

        self::assertSame(ThemeSections::BUILDER, $values[0], 'the default mode leads the list');
        self::assertEqualsCanonicalizing(ThemeSections::MODES, $values);
    }

    #[DataProvider('freeModes')]
    public function testFreeReadsBuilderModeAsShow(mixed $mode): void
    {
        self::assertTrue($this->resolver($mode, false)->shouldRender(self::BUILDER));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function freeModes(): array
    {
        return ['unset' => [null], 'stored builder' => ['builder'], 'unknown' => ['sometimes']];
    }

    public function testFreeHidesTheBuilderMode(): void
    {
        $values = array_column($this->source(false)->toOptionArray(), 'value');

        self::assertSame([ThemeSections::SHOW, ThemeSections::HIDE], $values);
    }

    private function source(bool $pro): Source
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn($pro);

        return new Source(new Edition($modules));
    }

    // ── observer ───────────────────────────────────────────────────────────────────────────────

    public function testTheHomePageWithBuilderContentGetsTheOffHandle(): void
    {
        self::assertSame([ThemeSections::HANDLE_OFF], $this->handlesAdded('cms_index_index', self::BUILDER));
    }

    public function testTheHomePageWithHtmlKeepsTheSections(): void
    {
        self::assertSame([], $this->handlesAdded('cms_index_index', '<p>Welcome</p>'));
    }

    public function testTheHeroDropsToAnH2WhenTheContentPrintsTheH1(): void
    {
        $banner = '{"_nebula":"content","schema":1,"tree":[{"uid":"a","type":"banner","data":{"headline_tag":"h1"}}]}';

        self::assertSame([ThemeSections::HANDLE_HERO_H2], $this->handlesAdded('cms_index_index', '<h1 class="x">Hi</h1>'));
        self::assertTrue(ThemeSections::hasOwnH1($banner));
        self::assertFalse(ThemeSections::hasOwnH1(str_replace('"h1"', '"h2"', $banner)));
        self::assertFalse(ThemeSections::hasOwnH1('<h2>Hi</h2><p>h1</p>'));
    }

    public function testAnotherCmsPageIsLeftAlone(): void
    {
        self::assertSame([], $this->handlesAdded('cms_page_view', self::BUILDER));
    }

    /**
     * @param mixed $mode
     * @return ThemeSections
     */
    private function resolver(mixed $mode, bool $pro = true): ThemeSections
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnCallback(
            static fn (string $path): mixed => $path === ThemeSections::XML_PATH ? $mode : null
        );

        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn($pro);

        return new ThemeSections($config, new Edition($modules));
    }

    /**
     * Run the observer for one request and collect the handles it added.
     *
     * @param string $action full action name
     * @param string $content the loaded page's content
     * @return list<string>
     */
    private function handlesAdded(string $action, string $content): array
    {
        $added = [];
        $update = $this->createStub(ProcessorInterface::class);
        $update->method('addHandle')->willReturnCallback(
            static function (string $handle) use (&$added, $update): ProcessorInterface {
                $added[] = $handle;
                return $update;
            }
        );
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);

        $observer = new HomeThemeSections($this->resolver('builder'), new DataObject(['content' => $content]));
        $observer->execute(new Observer(['full_action_name' => $action, 'layout' => $layout]));

        return $added;
    }
}
