<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use ArrayIterator;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Theme\Model\Theme;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Theme\Model\ResourceModel\Theme\Collection;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Console\Command\ThemeAudit;
use Nebula\NftCore\Model\Theme\UninstalledThemes;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

require_once __DIR__ . '/_files/generated-code.php';

/**
 * The distinction this whole check rests on is between a theme row that CLAIMS a directory and one
 * that does not. A virtual theme Magento creates carries no `theme_path`, so it claims nothing and
 * must never appear here; a physical theme whose files vanished keeps its path when Magento flips
 * it to virtual, and that row is the one that throws on activation (nebula-frontend#190).
 */
class UninstalledThemesTest extends TestCase
{
    public function testAThemeWhoseDirectoryIsRegisteredIsNotReported(): void
    {
        $subject = $this->subject(
            [$this->theme(7, 'frontend/Nebula/Nft', ThemeInterface::TYPE_PHYSICAL)],
            registered: ['frontend/Nebula/Nft']
        );

        self::assertSame([], $subject->find());
    }

    /**
     * The shape `createVirtualTheme()` produces. `theme_path` is null, so `getFullPath()` is null,
     * so it claims no directory. It is broken in other ways (nebula-frontend#1380), but not this one.
     */
    public function testAThemeWithNoPathIsNotReported(): void
    {
        $subject = $this->subject(
            [$this->theme(8, '', ThemeInterface::TYPE_VIRTUAL)],
            registered: []
        );

        self::assertSame([], $subject->find());
    }

    public function testAThemeClaimingAnAbsentDirectoryIsReported(): void
    {
        $subject = $this->subject(
            [$this->theme(9, 'frontend/Nebula/Atelier', ThemeInterface::TYPE_VIRTUAL, 'Atelier')],
            registered: []
        );

        self::assertSame(
            [[
                'id' => 9,
                'type' => 'virtual',
                'path' => 'frontend/Nebula/Atelier',
                'title' => 'Atelier',
                'assignedTo' => [],
            ]],
            $subject->find()
        );
    }

    /**
     * A store-scope selection is the harder case to notice: the default scope is fine, the admin
     * theme grid looks ordinary, and exactly one storefront throws.
     */
    public function testTheScopesThatSelectedItAreNamed(): void
    {
        $subject = $this->subject(
            [$this->theme(9, 'frontend/Nebula/Atelier', ThemeInterface::TYPE_VIRTUAL)],
            registered: [],
            defaultThemeId: 9,
            storeThemeIds: ['fr' => 9, 'nl' => 7]
        );

        self::assertSame(['default', 'store fr'], $subject->find()[0]['assignedTo']);
    }

    public function testAnUnselectedRowIsReportedAndPasses(): void
    {
        $output = new BufferedOutput();
        $code = $this->command([[
            'id' => 9,
            'type' => 'virtual',
            'path' => 'frontend/Nebula/Atelier',
            'title' => 'Atelier',
            'assignedTo' => [],
        ]])->run(new ArrayInput([]), $output);

        self::assertSame(Command::SUCCESS, $code);
        self::assertStringContainsString('frontend/Nebula/Atelier', $output->fetch());
    }

    /**
     * The exit code is the point of the check. A row nobody selected costs nothing until somebody
     * selects it; the same row selected anywhere is a storefront that throws on its first template
     * lookup, and a check that passed on that would be worse than no check.
     */
    public function testASelectedRowFails(): void
    {
        $output = new BufferedOutput();
        $code = $this->command([[
            'id' => 9,
            'type' => 'virtual',
            'path' => 'frontend/Nebula/Atelier',
            'title' => 'Atelier',
            'assignedTo' => ['default'],
        ]])->run(new ArrayInput([]), $output);

        self::assertSame(Command::FAILURE, $code);
        self::assertStringContainsString('SELECTED at default', $output->fetch());
    }

    public function testAnInstallWithNothingWrongSaysSo(): void
    {
        $output = new BufferedOutput();
        $code = $this->command([])->run(new ArrayInput([]), $output);

        self::assertSame(Command::SUCCESS, $code);
        self::assertStringContainsString('claims a directory has one', $output->fetch());
    }

    /**
     * @param list<array{id: int, type: string, path: string, title: string, assignedTo: list<string>}> $found
     */
    private function command(array $found): ThemeAudit
    {
        $themes = $this->createStub(UninstalledThemes::class);
        $themes->method('find')->willReturn($found);

        return new ThemeAudit($themes);
    }

    /**
     * @param list<Theme> $themes
     * @param list<string> $registered
     * @param array<string, int> $storeThemeIds
     */
    private function subject(
        array $themes,
        array $registered,
        int $defaultThemeId = 0,
        array $storeThemeIds = []
    ): UninstalledThemes {
        $collection = $this->createStub(Collection::class);
        $collection->method('getIterator')->willReturn(new ArrayIterator($themes));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            fn (string $type, string $path): ?string => $type === ComponentRegistrar::THEME
                && in_array($path, $registered, true) ? '/somewhere' : null
        );

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            fn (string $path, string $scope = 'default', $code = null) => $code === null
                ? $defaultThemeId
                : ($storeThemeIds[$code] ?? 0)
        );

        $stores = [];
        foreach (array_keys($storeThemeIds) as $storeCode) {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getCode')->willReturn($storeCode);
            $stores[] = $store;
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);

        return new UninstalledThemes($factory, $registrar, $scopeConfig, $storeManager);
    }

    private function theme(int $id, string $fullPath, int $type, string $title = 'A theme'): Theme
    {
        $theme = $this->createStub(Theme::class);
        $theme->method('getId')->willReturn($id);
        $theme->method('getFullPath')->willReturn($fullPath);
        $theme->method('getData')->willReturnCallback(
            fn (string $key = '', $index = null) => match ($key) {
                'type' => $type,
                'theme_title' => $title,
                default => null,
            }
        );

        return $theme;
    }
}
