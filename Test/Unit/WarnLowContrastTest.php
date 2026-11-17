<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Message\ManagerInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Token\ContrastCheck;
use Nebula\NftCore\Model\Token\TokenList;
use Nebula\NftCore\Model\Token\TokenValues;
use Nebula\NftCore\Observer\WarnLowContrast;
use PHPUnit\Framework\TestCase;

/**
 * Failing colour pairs reach the admin as one warning with readable names, however many store
 * views share them.
 */
class WarnLowContrastTest extends TestCase
{
    private const SKIN = [
        '--color-fg' => '#999999',
        '--color-muted' => '#000000',
        '--color-surface' => '#ffffff',
        '--color-bg' => '#ffffff',
        '--color-primary' => '#1d4ed8',
        '--color-on-primary' => '#ffffff',
        '--color-secondary' => '#000000',
        '--color-on-secondary' => '#ffffff',
        '--color-tertiary' => '#000000',
        '--color-on-tertiary' => '#ffffff',
    ];

    public function testTwoStoreViewsGiveOneWarningWithReadableNames(): void
    {
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::once())->method('addWarningMessage')->with(
            self::callback(static function (string $text): bool {
                return str_contains($text, 'Text on the page background (2.8:1, light mode)')
                    && !str_contains($text, 'color-fg');
            })
        );

        $this->observer($messages)->execute($this->event());
    }

    public function testNothingIsWarnedWhenEverythingPasses(): void
    {
        $messages = $this->createMock(ManagerInterface::class);
        $messages->expects(self::never())->method('addWarningMessage');

        $this->observer($messages, ['--color-fg' => '#000000', '--color-muted' => '#000000', '--color-surface' => '#ffffff'] + self::SKIN)->execute($this->event());
    }

    /**
     * @return Observer
     */
    private function event(): Observer
    {
        return new Observer(['event' => new Event(['store' => 0, 'website' => 0])]);
    }

    /**
     * @param ManagerInterface $messages
     * @param array<string, string> $tokens
     * @return WarnLowContrast
     */
    private function observer(ManagerInterface $messages, array $tokens = self::SKIN): WarnLowContrast
    {
        $registry = $this->createStub(SkinRegistry::class);
        $registry->method('get')->willReturn(['key' => 'x', 'tokens' => $tokens]);
        $registry->method('default')->willReturn('x');

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn(null);

        $stores = [];
        foreach ([1, 2] as $id) {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn($id);
            $stores[$id] = $store;
        }
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);

        $tokenList = new TokenList();

        return new WarnLowContrast(
            $registry,
            $tokenList,
            new TokenValues($scopeConfig, $tokenList),
            new ContrastCheck($tokenList),
            $scopeConfig,
            $storeManager,
            $messages
        );
    }
}
