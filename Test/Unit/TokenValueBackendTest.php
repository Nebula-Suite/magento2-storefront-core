<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Nebula\NftCore\Model\Config\Backend\TokenValue;
use Nebula\NftCore\Model\Token\TokenList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A token config field refuses a value the storefront would drop, and stores the one it will use.
 */
class TokenValueBackendTest extends TestCase
{
    /**
     * @param string $typed
     * @param string $stored
     */
    #[DataProvider('storedProvider')]
    public function testStoresTheValueTheStorefrontWillUse(string $typed, string $stored): void
    {
        $backend = $this->backend('nebula_nft/appearance/primary_color', $typed);
        $backend->beforeSave();

        self::assertSame($stored, $backend->getValue());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function storedProvider(): array
    {
        return [
            'a trailing semicolon' => ['red;', 'red'],
            'a bare hex' => ['7c8db5', '#7c8db5'],
            'a light-dark() pair' => ['light-dark(#7c8db5, #1e293b)', 'light-dark(#7c8db5, #1e293b)'],
            'var() of another token' => ['var(--color-secondary)', 'var(--color-secondary)'],
            'blank, for the theme default' => ['', ''],
        ];
    }

    /**
     * @param string $typed
     */
    #[DataProvider('refusedProvider')]
    public function testRefusesAValueTheStorefrontWouldDrop(string $typed): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('is not a valid value for Primary Brand Color.');

        $this->backend('nebula_nft/appearance/primary_color', $typed)->beforeSave();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedProvider(): array
    {
        return [
            'var() to a property that may not exist' => ['var(--nope)'],
            'var() of the token itself' => ['var(--color-primary)'],
            'light-dark() with words for halves' => ['light-dark(foo, bar)'],
            'a word' => ['banana'],
        ];
    }

    public function testAPathThatIsNoTokenIsLeftAlone(): void
    {
        $backend = $this->backend('nebula_nft/appearance/not_a_token', 'banana');
        $backend->beforeSave();

        self::assertSame('banana', $backend->getValue());
    }

    /**
     * @param string $path
     * @param string $value
     * @return TokenValue
     */
    private function backend(string $path, string $value): TokenValue
    {
        $context = $this->createStub(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createStub(ManagerInterface::class));
        $backend = new TokenValue(
            $context,
            $this->createStub(Registry::class),
            $this->createStub(ScopeConfigInterface::class),
            $this->createStub(TypeListInterface::class),
            new TokenList()
        );
        $backend->setPath($path);
        $backend->setValue($value);

        return $backend;
    }
}
