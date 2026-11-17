<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\ViewModel\OptionalViewModel;

/**
 * The resolver exists so a theme layout can reach into a package the stack
 * does not require without a missing class becoming a storefront 500 (#153).
 * Three properties carry that: a missing class is null rather than a throw,
 * a constructor failure is null rather than a throw, and resolution happens
 * once per class rather than once per call.
 */
class OptionalViewModelTest extends TestCase
{
    public function testMissingClassResolvesToNullWithoutTouchingTheObjectManager(): void
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects(self::never())->method('get');

        $optional = new OptionalViewModel($objectManager);

        /** @var class-string $gone a class that must not exist, which is the case under test */
        $gone = 'Siteation\NoSuchPackage\ViewModel\Gone';
        self::assertNull($optional->get($gone));
    }

    public function testExistingClassResolvesThroughTheObjectManager(): void
    {
        $instance = new \stdClass();
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects(self::once())->method('get')
            ->with(\stdClass::class)->willReturn($instance);

        $optional = new OptionalViewModel($objectManager);

        self::assertSame($instance, $optional->get(\stdClass::class));
    }

    public function testConstructionFailureResolvesToNullInsteadOfThrowing(): void
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('get')->willThrowException(new \RuntimeException('unbuildable'));

        $optional = new OptionalViewModel($objectManager);

        self::assertNull($optional->get(\stdClass::class));
    }

    public function testResolutionIsCachedPerClassIncludingFailures(): void
    {
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->expects(self::once())->method('get')
            ->willThrowException(new \RuntimeException('unbuildable'));

        $optional = new OptionalViewModel($objectManager);

        self::assertNull($optional->get(\stdClass::class));
        self::assertNull($optional->get(\stdClass::class));
    }
}
