<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Setup\InstallDataInterface;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Design\ThemeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Setup\RecurringData;

/**
 * Claiming the storefront for NFT, and the ordering that made the old version a no-op.
 *
 * The mechanism this file exists for is **when** the claim runs, not what it decides. Until
 * 2026-09-10 the claim was a data patch. Magento registers themes in `Magento_Theme`'s recurring
 * data script, which runs after every module's data patches, so on any store that met this package
 * through `composer require` the patch looked up a theme row that did not exist yet, wrote nothing,
 * and was recorded as applied. A data patch runs exactly once, so it could never self-correct: the
 * storefront stayed on whatever it was, on every real install, and only a fresh `setup:install` —
 * which runs both in one pass — looked like it worked.
 *
 * Two things follow, and both are asserted here rather than described.
 *
 * **A run that finds no theme must not spend the attempt.** That is the whole repair: install order
 * stops mattering because a run that arrives too early leaves the claim available to the next one.
 *
 * **A run that reaches a decision must spend it.** Recurring means every `setup:upgrade`, forever,
 * and a merchant who deliberately moves back to Luma must not have the storefront taken again on
 * the next one. So the marker records the attempt, not the outcome.
 *
 * The claim rule itself is unchanged from the patch and is re-asserted here because it is the part
 * a stranger's store feels: nothing configured, a dangling id, or one of Magento's stock themes is
 * fair game. A theme somebody chose is not.
 */
final class StorefrontThemeClaimTest extends TestCase
{
    private const THEME_FULL_PATH = 'frontend/Nebula/Nft';
    private const XML_PATH_THEME_ID = 'design/theme/theme_id';
    private const XML_PATH_CLAIMED = 'nebula_nft/setup/default_theme_claimed';
    private const NFT_THEME_ID = 7;

    // ── The slot, which is the fix ───────────────────────────────────────────────────────────

    public function testTheClaimIsARecurringDataScriptAndNotADataPatch(): void
    {
        // Magento resolves recurring data scripts by class name: <Module>\Setup\RecurringData,
        // cast to InstallDataInterface. Nothing declares this, so renaming the class or moving it
        // one namespace over turns the claim off with no error anywhere. Neither does moving it to
        // Setup\Recurring, which is the schema slot and runs before data patches — earlier than the
        // patch this replaced, not later.
        $this->assertTrue(
            is_subclass_of(RecurringData::class, InstallDataInterface::class),
            'The claim must implement InstallDataInterface to be run as a recurring data script'
        );
        $this->assertSame(
            'Nebula\NftCore\Setup\RecurringData',
            RecurringData::class,
            'Magento looks the recurring data script up by this exact class name'
        );

        // Until 2026-09-21 this asserted that Setup/Patch/Data did not exist at all. That was a
        // proxy: what must never come back is a data patch that DECIDES the claim, and back then
        // the module had no data patches of any kind, so "no directory" and "no claimant" were the
        // same sentence. They stopped being the same when the config-section rename shipped
        // MigrateConfigSectionToNebula, which moves the claim row between sections without reading
        // it — the opposite of claiming, and the thing that carries a merchant's earlier refusal
        // across the rename.
        //
        // So the assertion is now the invariant itself: no data patch in this module may name the
        // theme pointer or the claim marker. A future patch that tries to claim has to write one of
        // the two to do it.
        foreach (glob(dirname(__DIR__, 2) . '/Setup/Patch/Data/*.php') ?: [] as $patch) {
            $source = self::sourceWithoutComments((string) file_get_contents($patch));

            $this->assertStringNotContainsString(
                self::XML_PATH_THEME_ID,
                $source,
                basename($patch) . ' writes the theme pointer; the claim belongs to RecurringData, '
                . 'which is the only slot that runs after Magento has registered the theme'
            );
            $this->assertStringNotContainsString(
                self::XML_PATH_CLAIMED,
                $source,
                basename($patch) . ' names the claim marker; a data patch runs once and cannot '
                . 'self-correct, which is the bug this arrangement exists to prevent'
            );
        }
    }

    /**
     * The patch scan above reads code, not prose.
     *
     * A patch that migrates the claim row between sections has every reason to name it in its
     * docblock, and saying so is worth more than the grep is. Tokenising drops comments so the
     * assertion measures what the patch DOES.
     */
    private static function sourceWithoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }

    // ── Ordering: too early is not a decision ────────────────────────────────────────────────

    public function testARunThatFindsNoRegisteredThemeWritesNothingAtAll(): void
    {
        // The old failure, reproduced against the new code. An empty virtual theme is what
        // ThemeProvider answers when the row is absent — it is never null, so the id is the signal.
        $writer = $this->createMock(WriterInterface::class);
        $writer->expects($this->never())->method('save');

        $this->claim(
            $this->themeProvider($this->theme(null)),
            $writer,
            $this->scopeConfig(claimed: false, currentThemeId: null)
        );
    }

    public function testTheAttemptSurvivesARunThatArrivedBeforeTheThemeWasRegistered(): void
    {
        // Install order stops mattering here. The first upgrade finds nothing and leaves the claim
        // unspent; the next one, with the theme registered, takes it. A data patch could not do
        // this, because "applied" was recorded whether or not it wrote anything.
        $writer = $this->createMock(WriterInterface::class);
        $saved = [];
        $writer->expects($this->atLeastOnce())->method('save')->willReturnCallback(
            function (string $path, string $value) use (&$saved): void {
                $saved[$path] = $value;
            }
        );

        $tooEarly = $this->themeProvider($this->theme(null));
        $this->claim($tooEarly, $writer, $this->scopeConfig(claimed: false, currentThemeId: null));
        $this->assertSame([], $saved, 'Nothing decided, so nothing written and nothing spent');

        $registered = $this->themeProvider($this->theme(self::NFT_THEME_ID));
        $this->claim($registered, $writer, $this->scopeConfig(claimed: false, currentThemeId: null));

        $this->assertSame(
            [self::XML_PATH_THEME_ID => (string) self::NFT_THEME_ID, self::XML_PATH_CLAIMED => '1'],
            $saved,
            'The second upgrade claims the storefront and records that it did'
        );
    }

    // ── Recurring: the attempt is spent once ─────────────────────────────────────────────────

    public function testAClaimedInstallIsLeftAloneOnEveryLaterUpgrade(): void
    {
        // The hazard the marker exists for: a merchant moves the storefront back to Luma on
        // purpose. Luma is replaceable, so without the marker the next `setup:upgrade` would take
        // the storefront back and the merchant would have no way to say no.
        $themeProvider = $this->createMock(ThemeProviderInterface::class);
        $themeProvider->expects($this->never())->method('getThemeByFullPath');

        $writer = $this->createMock(WriterInterface::class);
        $writer->expects($this->never())->method('save');

        $this->claim($themeProvider, $writer, $this->scopeConfig(claimed: true, currentThemeId: '4'));
    }

    public function testTheMarkerRecordsTheAttemptEvenWhenTheStorefrontWasNotTaken(): void
    {
        // A store already running somebody's theme gets looked at once and then never again. The
        // alternative — leaving the attempt open — means a merchant who later trials Luma has the
        // storefront claimed out from under them by an unrelated upgrade.
        $writer = $this->createMock(WriterInterface::class);
        $writer->expects($this->once())
            ->method('save')
            ->with(self::XML_PATH_CLAIMED, '1', ScopeConfigInterface::SCOPE_TYPE_DEFAULT, 0);

        $this->claim(
            $this->themeProvider($this->theme(self::NFT_THEME_ID), $this->theme(9, 'frontend/Acme/Shop')),
            $writer,
            $this->scopeConfig(claimed: false, currentThemeId: '9')
        );
    }

    // ── The claim rule, unchanged from the patch ─────────────────────────────────────────────

    /**
     * @param string|null $currentThemeId what `design/theme/theme_id` holds at default scope
     * @param int|null $resolvedId the id that theme resolves to, null when it resolves to nothing
     * @param string $resolvedFullPath the full path that theme resolves to
     */
    #[DataProvider('unclaimedStorefronts')]
    public function testAnUnclaimedStorefrontIsTakenForNft(
        ?string $currentThemeId,
        ?int $resolvedId,
        string $resolvedFullPath
    ): void {
        $writer = $this->createMock(WriterInterface::class);
        $writer->expects($this->exactly(2))
            ->method('save')
            ->willReturnCallback(function (string $path, string $value, string $scope, int $scopeId): void {
                $this->assertSame(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, $scope);
                $this->assertSame(0, $scopeId);
                $this->assertSame(
                    $path === self::XML_PATH_THEME_ID ? (string) self::NFT_THEME_ID : '1',
                    $value
                );
            });

        $this->claim(
            $this->themeProvider($this->theme(self::NFT_THEME_ID), $this->theme($resolvedId, $resolvedFullPath)),
            $writer,
            $this->scopeConfig(claimed: false, currentThemeId: $currentThemeId)
        );
    }

    /**
     * @return array<string, array{0: string|null, 1: int|null, 2: string}>
     */
    public static function unclaimedStorefronts(): array
    {
        return [
            'nothing configured' => [null, null, ''],
            'configured empty' => ['', null, ''],
            'Magento Blank' => ['3', 3, 'frontend/Magento/blank'],
            'Magento Luma' => ['4', 4, 'frontend/Magento/luma'],
            // A dangling id renders nothing at all, so leaving it in place is the worse outcome.
            'an id that resolves to no theme' => ['404', null, ''],
        ];
    }

    public function testAThemeSomebodyChoseIsNotTaken(): void
    {
        $this->assertStorefrontSurvives(
            currentTheme: $this->theme(9, 'frontend/Acme/Shop'),
            currentThemeId: '9'
        );
    }

    public function testAStorefrontAlreadyOnNftIsNotRewritten(): void
    {
        // NFT is not in the replaceable list, so an install that was fixed by hand in admin before
        // this shipped is a no-op rather than a redundant write.
        $this->assertStorefrontSurvives(
            currentTheme: $this->theme(self::NFT_THEME_ID),
            currentThemeId: (string) self::NFT_THEME_ID
        );
    }

    private function assertStorefrontSurvives(ThemeInterface $currentTheme, string $currentThemeId): void
    {
        $writer = $this->createMock(WriterInterface::class);
        $saved = [];
        $writer->expects($this->atLeastOnce())->method('save')->willReturnCallback(
            function (string $path, string $value) use (&$saved): void {
                $saved[$path] = $value;
            }
        );

        $this->claim(
            $this->themeProvider($this->theme(self::NFT_THEME_ID), $currentTheme),
            $writer,
            $this->scopeConfig(claimed: false, currentThemeId: $currentThemeId)
        );

        $this->assertArrayNotHasKey(self::XML_PATH_THEME_ID, $saved);
        $this->assertSame(['1'], array_values($saved), 'Only the attempt is recorded');
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────

    private function claim(
        ThemeProviderInterface $themeProvider,
        WriterInterface $writer,
        ScopeConfigInterface $scopeConfig
    ): void {
        // The two setup arguments are the InstallDataInterface signature and nothing more; the
        // claim reads configuration, not the setup connection.
        (new RecurringData($themeProvider, $writer, $scopeConfig))->install(
            $this->createStub(ModuleDataSetupInterface::class),
            $this->createStub(ModuleContextInterface::class)
        );
    }

    private function themeProvider(ThemeInterface $nft, ?ThemeInterface $current = null): ThemeProviderInterface
    {
        // The full path is a contract with the theme package's registration.php, and nothing else
        // in this repository checks that the two agree, so it is asserted rather than stubbed.
        $themeProvider = $this->createMock(ThemeProviderInterface::class);
        $themeProvider->expects($this->once())
            ->method('getThemeByFullPath')
            ->with(self::THEME_FULL_PATH)
            ->willReturn($nft);
        $themeProvider->method('getThemeById')->willReturn($current ?? $this->theme(null));

        return $themeProvider;
    }

    private function scopeConfig(bool $claimed, ?string $currentThemeId): ScopeConfigInterface
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with(self::XML_PATH_CLAIMED, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn($claimed);
        $scopeConfig->method('getValue')
            ->with(self::XML_PATH_THEME_ID, ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn($currentThemeId);

        return $scopeConfig;
    }

    private function theme(?int $id, string $fullPath = self::THEME_FULL_PATH): ThemeInterface
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getId')->willReturn($id);
        $theme->method('getFullPath')->willReturn($fullPath);

        return $theme;
    }
}
