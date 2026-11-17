<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use ArrayIterator;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Theme\Model\ResourceModel\Theme as ThemeResource;
use Magento\Theme\Model\ResourceModel\Theme\Collection;
use Magento\Theme\Model\ResourceModel\Theme\CollectionFactory;
use Magento\Theme\Model\Theme;
use Magento\Theme\Model\Theme\Registration;
use Nebula\NftCore\Plugin\Theme\RegistrationGuard;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/_files/generated-code.php';

class RegistrationGuardTest extends TestCase
{
    /** @var array<int, int> theme id => saved type */
    private array $saved = [];

    /** @var list<string> */
    private array $removedCacheIds = [];

    public function testANebulaThemeWithoutFilesStaysPhysical(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')
            ->with($this->stringContains('frontend/Nebula/Nft'));

        $this->check([$this->theme(5, 'Nebula/Nft', ThemeInterface::TYPE_PHYSICAL)], registered: [], logger: $logger);

        self::assertSame([], $this->saved);
    }

    public function testAnotherThemeWithoutFilesIsDemotedAsCoreDoes(): void
    {
        $this->check([$this->theme(9, 'Vendor/Gone', ThemeInterface::TYPE_PHYSICAL)], registered: []);

        self::assertSame([9 => ThemeInterface::TYPE_VIRTUAL], $this->saved);
        self::assertSame(['theme-by-id-9', 'themefrontend/Vendor/Gone'], $this->removedCacheIds);
    }

    public function testAPhysicalThemeWithFilesIsLeftAlone(): void
    {
        $this->check(
            [$this->theme(5, 'Nebula/Nft', ThemeInterface::TYPE_PHYSICAL)],
            registered: ['frontend/Nebula/Nft']
        );

        self::assertSame([], $this->saved);
        self::assertSame([], $this->removedCacheIds);
    }

    /**
     * Core creates virtual themes with no path, so a virtual row that carries a path is always a
     * physical theme demoted earlier. Once its files are back it is promoted, Nebula or not.
     */
    public function testADemotedThemeWhoseFilesAreBackIsPromoted(): void
    {
        $this->check(
            [$this->theme(9, 'Vendor/Back', ThemeInterface::TYPE_VIRTUAL)],
            registered: ['frontend/Vendor/Back']
        );

        self::assertSame([9 => ThemeInterface::TYPE_PHYSICAL], $this->saved);
        self::assertSame(['theme-by-id-9', 'themefrontend/Vendor/Back'], $this->removedCacheIds);
    }

    public function testADemotedThemeWithoutFilesStaysVirtual(): void
    {
        $this->check([$this->theme(9, 'Vendor/Gone', ThemeInterface::TYPE_VIRTUAL)], registered: []);

        self::assertSame([], $this->saved);
    }

    public function testAVirtualThemeWithoutAPathIsLeftAlone(): void
    {
        $this->check([$this->theme(10, '', ThemeInterface::TYPE_VIRTUAL)], registered: []);

        self::assertSame([], $this->saved);
    }

    public function testCoreIsNeverCalled(): void
    {
        $called = false;
        $guard = $this->guard([], [], $this->createStub(LoggerInterface::class));
        $subject = $this->createStub(Registration::class);

        self::assertSame($subject, $guard->aroundCheckPhysicalThemes($subject, function () use (&$called) {
            $called = true;
        }));
        self::assertFalse($called);
    }

    /**
     * @param list<Theme> $themes
     * @param list<string> $registered
     */
    private function check(array $themes, array $registered, ?LoggerInterface $logger = null): void
    {
        $guard = $this->guard($themes, $registered, $logger ?? $this->createStub(LoggerInterface::class));
        $guard->aroundCheckPhysicalThemes($this->createStub(Registration::class), fn () => null);
    }

    /**
     * @param list<Theme> $themes
     * @param list<string> $registered
     */
    private function guard(array $themes, array $registered, LoggerInterface $logger): RegistrationGuard
    {
        $collection = $this->createStub(Collection::class);
        $collection->method('getIterator')->willReturn(new ArrayIterator($themes));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $resource = $this->createStub(ThemeResource::class);
        $resource->method('save')->willReturnCallback(function (AbstractModel $theme) use ($resource) {
            $this->saved[(int) $theme->getId()] = (int) $theme->getData('type');
            return $resource;
        });

        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPath')->willReturnCallback(
            fn (string $type, string $path): ?string => $type === ComponentRegistrar::THEME
                && in_array($path, $registered, true) ? '/somewhere' : null
        );

        $cache = $this->createStub(CacheInterface::class);
        $cache->method('remove')->willReturnCallback(function (string $id): bool {
            $this->removedCacheIds[] = $id;
            return true;
        });

        return new RegistrationGuard($factory, $resource, $registrar, $cache, $logger);
    }

    private function theme(int $id, string $themePath, int $type): Theme
    {
        $data = ['type' => $type];
        $theme = $this->createStub(Theme::class);
        $theme->method('getId')->willReturn($id);
        $theme->method('getThemePath')->willReturn($themePath === '' ? null : $themePath);
        $theme->method('getFullPath')->willReturn($themePath === '' ? null : 'frontend/' . $themePath);
        $theme->method('getData')->willReturnCallback(
            function (string $key = '', $index = null) use (&$data) {
                return $data[$key] ?? null;
            }
        );
        $theme->method('setData')->willReturnCallback(
            function ($key, $value = null) use (&$data, $theme) {
                $data[$key] = $value;
                return $theme;
            }
        );

        return $theme;
    }
}
