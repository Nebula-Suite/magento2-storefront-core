<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Nebula\NftCore\ViewModel\MenuLink;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The extra menu link: off until both text and link are set, a path resolved against the store.
 */
class MenuLinkTest extends TestCase
{
    /**
     * @return array<string, array{0: ?string, 1: ?string, 2: bool}>
     */
    public static function completeness(): array
    {
        return [
            'nothing set' => [null, null, false],
            'text only' => ['The field guide', null, false],
            'link only' => [null, '/gear-guide', false],
            'blank text' => ['  ', '/gear-guide', false],
            'both' => ['The field guide', '/gear-guide', true],
        ];
    }

    /**
     * @param string|null $label
     * @param string|null $url
     * @param bool $enabled
     */
    #[DataProvider('completeness')]
    public function testShowsOnlyWithTextAndLink(?string $label, ?string $url, bool $enabled): void
    {
        self::assertSame($enabled, $this->link($label, $url)->isEnabled());
    }

    public function testAFullUrlIsKept(): void
    {
        self::assertSame('https://example.com/guide', $this->link('Guide', ' https://example.com/guide ')->href());
    }

    public function testAPathResolvesAgainstTheStore(): void
    {
        $url = $this->createMock(UrlInterface::class);
        $url->expects(self::once())->method('getUrl')
            ->with('', ['_direct' => 'gear-guide'])
            ->willReturn('https://shop.test/gear-guide');

        self::assertSame('https://shop.test/gear-guide', $this->link('Guide', '/gear-guide', $url)->href());
    }

    public function testArrowIsReadFromTheStoreFlag(): void
    {
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->expects(self::once())->method('isSetFlag')
            ->with(MenuLink::XML_ARROW, ScopeInterface::SCOPE_STORE)
            ->willReturn(true);

        self::assertTrue((new MenuLink($config, $this->createStub(UrlInterface::class)))->hasArrow());
    }

    /**
     * @param string|null $label
     * @param string|null $url
     * @param UrlInterface|null $urlBuilder
     * @return MenuLink
     */
    private function link(?string $label, ?string $url, ?UrlInterface $urlBuilder = null): MenuLink
    {
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('getValue')->willReturnMap([
            [MenuLink::XML_LABEL, ScopeInterface::SCOPE_STORE, null, $label],
            [MenuLink::XML_URL, ScopeInterface::SCOPE_STORE, null, $url],
        ]);

        return new MenuLink($config, $urlBuilder ?? $this->createStub(UrlInterface::class));
    }
}
