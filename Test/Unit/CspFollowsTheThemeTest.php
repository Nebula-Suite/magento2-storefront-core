<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Csp\Api\ModeConfigManagerInterface;
use Magento\Csp\Model\Mode\Data\ModeConfigured;
use Magento\Framework\App\Area;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\ActiveTheme;
use Nebula\NftCore\Plugin\Csp\StorefrontMode;

/**
 * The question `etc/config.xml` cannot ask: which theme is this store view running?
 *
 * A `<default>` block is the fallback for every store view in the installation. It has a scope
 * dimension and no theme dimension, so NFT's strict `script-src`, its strict `style-src` and its
 * enforce mode reached store views running Luma, Hyvä or anything else, and broke them on the next
 * cache flush. Nothing errors on this side: the policy is a header, and the damage is in a browser
 * console on a page nobody in the office loads.
 *
 * So the exception is made at request time, and this file covers the two pieces that decide it:
 * `ActiveTheme`, which answers the question, and the mode plugin, which acts on it.
 *
 * **The answer is three-valued, and the third value is why this file grew.** The callers pull in
 * opposite directions — two harden, one widens back, one downgrades the mode — so "I could not
 * tell" has to be distinguishable from a definite answer or one of them does the unsafe thing
 * silently. It did: `ActiveTheme` read the theme off the loaded design, which is not loaded when
 * full-page cache answers the request, so **every cache hit** reported "not NFT" for NFT's own
 * storefront and got `'unsafe-inline' 'unsafe-eval'` back in report-only. It survived a batch of
 * verification because every measurement was taken straight after a cache flush, which is always a
 * miss. The theme now comes from configuration, and unknown means nobody acts.
 *
 * The mode plugin carries the second half of the same lesson. NFT ships enforce where Magento ships
 * report-only, so on a store view NFT does not own it steps back — but only when nobody has said
 * otherwise. `ScopeConfigInterface` merges `config.xml` defaults with stored rows and returns one
 * value, so a shipped default is indistinguishable from a merchant's decision at that call site.
 * That is exactly how the variant engine shipped a dead branch for eight weeks. The plugin asks a
 * question a default cannot fake: does a row exist.
 */
final class CspFollowsTheThemeTest extends TestCase
{
    private const NFT = 'frontend/Nebula/Nft';

    // ── ActiveTheme ──────────────────────────────────────────────────────────────────────────

    public function testTheThemeItselfCounts(): void
    {
        $this->assertTrue($this->activeTheme(chain: [self::NFT])->isNft());
    }

    public function testTheThemeComesFromConfigurationRatherThanTheLoadedDesign(): void
    {
        // The whole point. `getDesignTheme()` needs Area::load('design'), which does not happen when
        // full-page cache answers the request, so anything reading it decided NFT's own cached pages
        // belonged to somebody else. `getConfigurationDesignTheme()` is a scope-config read and is
        // available whether or not a single template rendered.
        $design = $this->createMock(DesignInterface::class);
        $design->expects($this->never())->method('getDesignTheme');
        $design->expects($this->once())
            ->method('getConfigurationDesignTheme')
            ->with(Area::AREA_FRONTEND)
            ->willReturn('7');

        $this->assertTrue($this->activeThemeWith($design, $this->themeProvider(7, [self::NFT]))->isNft());
    }

    public function testAThemeConfiguredByFullPathResolvesToo(): void
    {
        // Design Configuration stores an id; a store configured from a file stores a path. Both
        // spellings are valid and both reach here, and reading only one of them would make the
        // other look like somebody else's storefront.
        $design = $this->createStub(DesignInterface::class);
        $design->method('getConfigurationDesignTheme')->willReturn(self::NFT);

        $provider = $this->createStub(ThemeProviderInterface::class);
        $provider->method('getThemeByFullPath')->willReturn($this->theme(7, [self::NFT]));

        $this->assertTrue($this->activeThemeWith($design, $provider)->isNft());
    }

    public function testTheAnswerIsResolvedOnceForTheRequest(): void
    {
        // Four callers ask, on every request, and the answer cannot change inside one.
        $design = $this->createMock(DesignInterface::class);
        $design->expects($this->once())->method('getConfigurationDesignTheme')->willReturn('7');

        $activeTheme = $this->activeThemeWith($design, $this->themeProvider(7, [self::NFT]));
        $activeTheme->isNft();
        $activeTheme->isNft();
        $activeTheme->isNft();

        $this->assertTrue($activeTheme->isNft());
    }

    public function testAThemeInheritingFromNftCounts(): void
    {
        // A merchant who customises NFT in admin gets a VIRTUAL theme. Its own full path is not
        // `frontend/Nebula/Nft` — it is generated — and its parent is NFT. Comparing the active
        // theme's own path alone would read that store as somebody else's and hand it the
        // permissive policy, on the storefront the strict one was built for.
        $this->assertTrue(
            $this->activeTheme(chain: [self::NFT, 'frontend/Nebula/Nft_merchant_copy'])->isNft()
        );
    }

    public function testSomebodyElsesThemeDoesNot(): void
    {
        $this->assertFalse($this->activeTheme(chain: ['frontend/Magento/blank', 'frontend/Magento/luma'])->isNft());
    }

    public function testNothingConfiguredIsUnknownRatherThanSomebodyElses(): void
    {
        // `null`, not `false`. False means "definitely another theme" and is what the widening
        // collector and the mode downgrade act on; a store with nothing configured has told us
        // nothing, and acting on nothing is how the policy was lost on cache hits.
        $design = $this->createStub(DesignInterface::class);
        $design->method('getConfigurationDesignTheme')->willReturn('');

        $this->assertNull($this->activeThemeWith($design, $this->createStub(ThemeProviderInterface::class))->isNft());
    }

    public function testADanglingThemeIdIsUnknownRatherThanSomebodyElses(): void
    {
        // getThemeById answers an unloaded theme rather than null when the id does not exist. That
        // renders nothing at all, and it is certainly not a reason to widen the policy.
        $design = $this->createStub(DesignInterface::class);
        $design->method('getConfigurationDesignTheme')->willReturn('404');

        $provider = $this->createStub(ThemeProviderInterface::class);
        $provider->method('getThemeById')->willReturn($this->theme(null, []));

        $this->assertNull($this->activeThemeWith($design, $provider)->isNft());
    }

    public function testAThemeWithNoInheritanceChainIsStillReadByItsOwnPath(): void
    {
        // getInheritedThemes() answers an empty array on an unloaded theme, and reading that as
        // "not NFT" would silently hand NFT's own storefront the permissive policy.
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getId')->willReturn(7);
        $theme->method('getInheritedThemes')->willReturn([]);
        $theme->method('getFullPath')->willReturn(self::NFT);

        $this->assertTrue($this->activeThemeFor($theme)->isNft());
    }

    public function testTheAdminIsNotAStorefrontAtAll(): void
    {
        // Unknown rather than false, for the same reason: the admin has its own policy and nothing
        // here should reach it in either direction.
        $this->assertNull($this->activeTheme(chain: [self::NFT], frontend: false)->isNft());
    }

    #[DataProvider('unusableDesignStates')]
    public function testAnUnusableDesignIsNotAFatal(\Throwable $failure): void
    {
        // Policies are built on `controller_front_send_response_before`, and this class is also
        // reachable from CLI and from early bootstrap. A policy build is not the place to discover
        // that configuration cannot be read.
        $design = $this->createStub(DesignInterface::class);
        $design->method('getConfigurationDesignTheme')->willThrowException($failure);

        $this->assertNull(
            $this->activeThemeWith($design, $this->createStub(ThemeProviderInterface::class))->isNft()
        );
    }

    /**
     * @return array<string, array{0: \Throwable}>
     */
    public static function unusableDesignStates(): array
    {
        return [
            'Magento says so politely' => [new LocalizedException(__('Design is not loaded'))],
            'and anything else it throws' => [new \RuntimeException('no design')],
        ];
    }

    // ── The mode plugin ──────────────────────────────────────────────────────────────────────

    public function testEnforceIsHandedBackAsReportOnlyOnAStoreViewThatIsNotNfts(): void
    {
        $result = $this->plugin(nft: false, storedRow: false)
            ->afterGetConfigured($this->modeManager(), new ModeConfigured(false, null));

        $this->assertTrue($result->isReportOnly(), 'Magento ships report-only; NFT is why this view was not');
    }

    public function testTheReportUriSurvivesTheDowngrade(): void
    {
        // Report-only with nowhere to report is a policy nobody ever reads.
        $result = $this->plugin(nft: false, storedRow: false)
            ->afterGetConfigured($this->modeManager(), new ModeConfigured(false, 'https://reports.test/csp'));

        $this->assertSame('https://reports.test/csp', $result->getReportUri());
    }

    public function testNftsOwnStoreViewKeepsEnforcing(): void
    {
        $configured = new ModeConfigured(false, null);

        $this->assertSame(
            $configured,
            $this->plugin(nft: true, storedRow: false)->afterGetConfigured($this->modeManager(), $configured)
        );
    }

    public function testAStoredValueMeansSomebodyChoseAndTheChoiceStands(): void
    {
        // A row at any scope, however it was set. This is the only thing separating NFT's shipped
        // default from a merchant's decision, because scope config returns the same value for both.
        $configured = new ModeConfigured(false, null);

        $this->assertSame(
            $configured,
            $this->plugin(nft: false, storedRow: true)->afterGetConfigured($this->modeManager(), $configured)
        );
    }

    public function testAlreadyReportOnlyIsLeftExactlyAsItIs(): void
    {
        $configured = new ModeConfigured(true, null);

        $this->assertSame(
            $configured,
            $this->plugin(nft: false, storedRow: false)->afterGetConfigured($this->modeManager(), $configured)
        );
    }

    public function testTheRowIsLookedUpOnceHoweverOftenTheModeIsAsked(): void
    {
        // getConfigured() is called per policy render and the path is not the leading column of
        // core_config_data's key, so this is a scan. Once per request is enough.
        $plugin = $this->plugin(nft: false, storedRow: false, expectedQueries: 1);

        $plugin->afterGetConfigured($this->modeManager(), new ModeConfigured(false, null));
        $plugin->afterGetConfigured($this->modeManager(), new ModeConfigured(false, null));
    }

    public function testNoRowReadsAsNoOpinionRatherThanAsAnEmptyString(): void
    {
        // fetchOne() is declared as returning string and answers false when there is no row, so a
        // comparison against '' would read "nobody chose" as "somebody chose" and NFT would keep
        // enforcing its policy on a storefront it does not own. The cast is what covers both
        // spellings, and it is the same trap a neighbouring package deleted a branch over.
        $result = $this->plugin(nft: false, storedRow: false)
            ->afterGetConfigured($this->modeManager(), new ModeConfigured(false, null));

        $this->assertTrue($result->isReportOnly());
    }

    // ── Doubles ──────────────────────────────────────────────────────────────────────────────

    /**
     * @param string[] $chain theme full paths, root first, as getInheritedThemes() answers them
     */
    private function activeTheme(array $chain, bool $frontend = true): ActiveTheme
    {
        $themes = [];
        foreach ($chain as $fullPath) {
            $theme = $this->createStub(ThemeInterface::class);
            $theme->method('getFullPath')->willReturn($fullPath);
            $themes[] = $theme;
        }

        $active = $themes[count($themes) - 1];
        $active->method('getInheritedThemes')->willReturn($themes);
        $active->method('getId')->willReturn(7);

        return $this->activeThemeFor($active, $frontend);
    }

    private function activeThemeFor(ThemeInterface $theme, bool $frontend = true): ActiveTheme
    {
        $design = $this->createStub(DesignInterface::class);
        $design->method('getConfigurationDesignTheme')->willReturn('7');

        $provider = $this->createStub(ThemeProviderInterface::class);
        $provider->method('getThemeById')->willReturn($theme);

        return new ActiveTheme($design, $provider, $this->appState($frontend));
    }

    private function activeThemeWith(
        DesignInterface $design,
        ThemeProviderInterface $provider,
        bool $frontend = true
    ): ActiveTheme {
        return new ActiveTheme($design, $provider, $this->appState($frontend));
    }

    /**
     * @param string[] $chain theme full paths, root first
     */
    private function themeProvider(int $id, array $chain): ThemeProviderInterface
    {
        $provider = $this->createStub(ThemeProviderInterface::class);
        $provider->method('getThemeById')->willReturn($this->theme($id, $chain));

        return $provider;
    }

    /**
     * @param string[] $chain theme full paths, root first, as getInheritedThemes() answers them
     */
    private function theme(?int $id, array $chain): ThemeInterface
    {
        $themes = [];
        foreach ($chain as $fullPath) {
            $ancestor = $this->createStub(ThemeInterface::class);
            $ancestor->method('getFullPath')->willReturn($fullPath);
            $themes[] = $ancestor;
        }

        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getId')->willReturn($id);
        $theme->method('getInheritedThemes')->willReturn($themes);
        $theme->method('getFullPath')->willReturn($chain[count($chain) - 1] ?? '');

        return $theme;
    }

    private function appState(bool $frontend): State
    {
        $state = $this->createStub(State::class);
        $state->method('getAreaCode')->willReturn($frontend ? Area::AREA_FRONTEND : Area::AREA_ADMINHTML);

        return $state;
    }

    private function modeManager(): ModeConfigManagerInterface
    {
        return $this->createStub(ModeConfigManagerInterface::class);
    }

    private function plugin(bool $nft, bool $storedRow, ?int $expectedQueries = null): StorefrontMode
    {
        $activeTheme = $this->createStub(ActiveTheme::class);
        $activeTheme->method('isNft')->willReturn($nft);

        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('limit')->willReturnSelf();

        // fetchOne() answers false, not '', when there is no row. That spelling is the point of
        // testNoRowReadsAsNoOpinionRatherThanAsAnEmptyString, so it is what the double returns.
        $answer = $storedRow ? '42' : false;

        if ($expectedQueries === null) {
            $connection = $this->createStub(AdapterInterface::class);
            $connection->method('fetchOne')->willReturn($answer);
        } else {
            $connection = $this->createMock(AdapterInterface::class);
            $connection->expects($this->exactly($expectedQueries))->method('fetchOne')->willReturn($answer);
        }

        $connection->method('select')->willReturn($select);

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturn('core_config_data');

        return new StorefrontMode($activeTheme, $resource);
    }
}
