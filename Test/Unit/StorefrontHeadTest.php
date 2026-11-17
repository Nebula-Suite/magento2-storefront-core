<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Template\Context;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Block\Assets;
use Nebula\NftCore\Model\Dev\ViteHmr;
use Nebula\NftCore\Model\Assets\EmittedStylesheets;
use Nebula\NftCore\Model\ModuleAsset\Registry as ModuleAssetRegistry;
use Nebula\NftCore\ViewModel\Assets\ViteManifest;
use Nebula\NftCore\ViewModel\ThemeConfig;

/**
 * What goes into the storefront `<head>`: the asset tags.
 *
 * The asset block is where an unbuilt theme has to degrade rather than break. A missing entry
 * produces **no tag at all** instead of a `src=""`, because an empty src resolves to the current
 * document — the browser re-requests the page as a script, and every page view becomes two.
 *
 * The theme has one CSS build, so every skin gets the core stylesheet, even when a stale manifest
 * still lists the CSS-only skin bundle it used to swap in.
 */
class StorefrontHeadTest extends TestCase
{
    // ── the asset tags ─────────────────────────────────────────────────────────────────────────

    public function testABuiltEntryBecomesAModuleScript(): void
    {
        $assets = $this->assets(manifest: ['ts/core.ts' => 'dist/nft-core.a1b2.js']);

        $this->assertSame(
            '<script type="module" src="https://shop.test/static/dist/nft-core.a1b2.js"></script>',
            $assets->moduleScript('ts/core.ts')
        );
    }

    /**
     * An unresolved entry emits nothing. A `src=""` resolves to the current document, so the browser
     * fetches the page again and tries to execute the HTML — one missing entry doubles every page
     * view on the site.
     */
    public function testAnUnresolvedEntryEmitsNoTagRatherThanAnEmptySrc(): void
    {
        $assets = $this->assets(manifest: []);

        $this->assertNull($assets->url('ts/core.ts'));
        $this->assertSame('', $assets->moduleScript('ts/core.ts'));
    }

    /**
     * The empty tag is right for shoppers and wrong for the developer staring at a page with no
     * script and no signal (issue #72): in developer mode the miss is logged, naming the entry, so
     * a typo or an unbuilt theme surfaces in the log instead of nowhere.
     *
     * This is the regression pin #46 asks for (every fixed defect has a test that fails against
     * the old code), and it is PROVEN: with the #72 fix hunk reversed out of Assets.php this is
     * the one spec that goes red — no logger call, expectation unmet — while the other 45 stay
     * green. The old behaviour is a bare early return, so a regression fails instantly; nothing
     * here can hang. The three assertions pin the ACTIONABLE half of the criterion too: the
     * warning must name the entry, point at the manifest, and give the build command — a warning
     * that says less than that is the silence #72 complained about, wearing a log line.
     */
    public function testAnUnresolvedEntryWarnsInDeveloperMode(): void
    {
        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with($this->logicalAnd(
                $this->stringContains("Vite entry 'ts/typo.ts' did not resolve"),
                $this->stringContains('manifest.json'),
                $this->stringContains('npm run build')
            ));

        $assets = $this->assets(
            manifest: [],
            mode: \Magento\Framework\App\State::MODE_DEVELOPER,
            logger: $logger
        );

        $this->assertSame('', $assets->moduleScript('ts/typo.ts'));
    }

    /** Production output (and its log) is unchanged: the miss stays silent by design. */
    public function testAnUnresolvedEntryStaysSilentInProduction(): void
    {
        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $assets = $this->assets(manifest: [], logger: $logger);

        $this->assertSame('', $assets->moduleScript('ts/typo.ts'));
    }

    /** A resolved entry never logs, in any mode. */
    public function testAResolvedEntryDoesNotWarnInDeveloperMode(): void
    {
        $logger = $this->createMock(\Psr\Log\LoggerInterface::class);
        $logger->expects($this->never())->method('warning');

        $assets = $this->assets(
            manifest: ['ts/core.ts' => 'dist/nft-core.a1b2.js'],
            mode: \Magento\Framework\App\State::MODE_DEVELOPER,
            logger: $logger
        );

        $this->assertStringContainsString('nft-core.a1b2.js', $assets->moduleScript('ts/core.ts'));
    }

    /** In HMR the entry is served by the dev server, so the manifest is not consulted at all. */
    public function testInHmrTheEntryComesFromTheDevServer(): void
    {
        $assets = $this->assets(manifest: ['ts/core.ts' => 'dist/built.js'], hmrOrigin: 'http://localhost:5173');

        $this->assertSame('http://localhost:5173/ts/core.ts', $assets->url('ts/core.ts'));
    }

    /**
     * And the manifest is not consulted at all. It is a file read behind that call, on every entry,
     * on every request of a dev session where the answer is thrown away.
     */
    public function testTheManifestIsNotReadInHmr(): void
    {
        $assets = $this->assets(manifest: ['ts/core.ts' => 'dist/built.js'], hmrOrigin: 'http://localhost:5173');

        $assets->url('ts/core.ts');

        $this->assertSame([], $this->manifestLookups);
    }

    /** A leading slash on the entry does not produce a doubled one against the dev origin. */
    public function testTheDevServerUrlDoesNotDoubleItsSlash(): void
    {
        $assets = $this->assets(hmrOrigin: 'http://localhost:5173');

        $this->assertSame('http://localhost:5173/ts/core.ts', $assets->url('/ts/core.ts'));
    }

    /**
     * The HMR client has to be in the head before any entry module, or hot updates never connect.
     * Outside HMR it is nothing — a dev-server tag on a production page is a request to a host that
     * is not there.
     */
    #[DataProvider('hmrClientProvider')]
    public function testTheHmrClientTagIsEmittedOnlyInHmr(?string $origin, string $expected): void
    {
        $this->assertSame($expected, $this->assets(hmrOrigin: $origin)->hmrClient());
    }

    /**
     * @return array<string, array{0: string|null, 1: string}>
     */
    public static function hmrClientProvider(): array
    {
        return [
            'in HMR' => [
                'http://localhost:5173',
                '<script type="module" src="http://localhost:5173/@vite/client"></script>',
            ],
            'in production' => [null, ''],
        ];
    }

    /** Stylesheets are Vite's job in HMR, so emitting a link tag there would fight the hot reload. */
    public function testNoStylesheetIsLinkedInHmr(): void
    {
        $assets = $this->assets(
            cssPaths: ['ts/core.ts' => ['dist/nft.9f8e.css']],
            hmrOrigin: 'http://localhost:5173'
        );

        $this->assertSame('', $assets->stylesheets());
    }

    /** The default skin uses the CSS extracted from the core entry. */
    public function testTheDefaultSkinLinksTheCoreStylesheet(): void
    {
        $assets = $this->assets(cssPaths: ['ts/core.ts' => ['dist/nft.9f8e.css']]);

        $this->assertSame(
            '<link rel="stylesheet" href="https://shop.test/static/dist/nft.9f8e.css">',
            $assets->stylesheets()
        );
    }

    /** Every stylesheet the entry pulls in is linked, in order. */
    public function testEveryStylesheetTheEntryPullsInIsLinked(): void
    {
        $assets = $this->assets(cssPaths: ['ts/core.ts' => ['dist/a.css', 'dist/b.css']]);

        $this->assertSame(
            '<link rel="stylesheet" href="https://shop.test/static/dist/a.css">'
            . '<link rel="stylesheet" href="https://shop.test/static/dist/b.css">',
            $assets->stylesheets()
        );
    }

    /**
     * A manifest from an older build can still list the CSS-only skin bundle the theme used to swap
     * in. The theme has one build now, so the core stylesheet is linked regardless.
     */
    public function testAStaleSkinBundleInTheManifestIsIgnored(): void
    {
        $assets = $this->assets(
            manifest: ['css/skins/fylgja/skin.css' => 'dist/fylgja.1a2b.css'],
            cssPaths: ['ts/core.ts' => ['dist/nft.9f8e.css']]
        );

        $this->assertSame(
            '<link rel="stylesheet" href="https://shop.test/static/dist/nft.9f8e.css">',
            $assets->stylesheets()
        );
    }

    /**
     * Every URL these tags print goes through the escaper. The block builds markup by string
     * concatenation, so nothing else stands between a URL and the attribute it lands in.
     */
    public function testEveryPrintedUrlIsEscaped(): void
    {
        $assets = $this->assets(
            manifest: ['ts/core.ts' => 'dist/nft.js'],
            cssPaths: ['ts/core.ts' => ['dist/nft.css']],
            moduleCss: ['Vendor_Styled::css/module.css'],
            moduleJs: ['Vendor_Behaviour::js/module.js']
        );

        // In the order root.phtml prints them, so the list below doubles as a record of the
        // document order: module CSS, theme CSS, core script, module scripts.
        $assets->moduleStylesheets();
        $assets->stylesheets();
        $assets->moduleScript('ts/core.ts');
        $assets->moduleScripts();

        $this->assertSame(
            [
                'https://shop.test/static/Vendor_Styled::css/module.css',
                'https://shop.test/static/dist/nft.css',
                'https://shop.test/static/dist/nft.js',
                'https://shop.test/static/Vendor_Behaviour::js/module.js',
            ],
            $this->escaped
        );
    }

    /** An unbuilt theme links nothing rather than an empty href. */
    public function testAnUnbuiltThemeLinksNothing(): void
    {
        $this->assertSame('', $this->assets()->stylesheets());
    }

    /**
     * A module's own stylesheet, linked by asset id so the view-file fallback resolves it — which is
     * also what lets a theme override a module's CSS by shipping its own copy of the same id.
     */
    public function testAModuleStylesheetIsLinkedByAssetId(): void
    {
        $assets = $this->assets(moduleCss: ['Vendor_Styled::css/module.css']);

        $this->assertSame(
            '<link rel="stylesheet" href="https://shop.test/static/Vendor_Styled::css/module.css">',
            $assets->moduleStylesheets()
        );
    }

    /** A module's NFT stylesheet follows every module.css, so it can restyle what module.css sets. */
    public function testNftStylesheetsFollowModuleStylesheets(): void
    {
        $assets = $this->assets(
            moduleCss: ['Vendor_A::css/module.css', 'Vendor_B::css/module.css'],
            moduleNftCss: ['Vendor_A::css/nft.css']
        );

        $this->assertSame(
            '<link rel="stylesheet" href="https://shop.test/static/Vendor_A::css/module.css">'
            . '<link rel="stylesheet" href="https://shop.test/static/Vendor_B::css/module.css">'
            . '<link rel="stylesheet" href="https://shop.test/static/Vendor_A::css/nft.css">',
            $assets->moduleStylesheets()
        );
    }

    /**
     * They survive HMR, unlike the theme bundle. Vite neither builds nor serves them, so suppressing
     * them there would unstyle every module for the whole of a development session.
     */
    public function testModuleStylesheetsAreLinkedInHmrToo(): void
    {
        $assets = $this->assets(
            hmrOrigin: 'http://localhost:5173',
            moduleCss: ['Vendor_Styled::css/module.css']
        );

        $this->assertSame(
            '<link rel="stylesheet" href="https://shop.test/static/Vendor_Styled::css/module.css">',
            $assets->moduleStylesheets()
        );
    }

    /** A preload must carry `crossorigin`, or the browser fetches the font a second time. */
    public function testSkinFontsArePreloadedWithCrossorigin(): void
    {
        $assets = $this->assets(fontPreloads: ['Vendor_Skin::fonts/manrope.woff2']);

        $this->assertSame(
            '<link rel="preload" href="https://shop.test/static/Vendor_Skin::fonts/manrope.woff2" as="font" type="font/woff2" crossorigin>',
            $assets->skinFonts()
        );
        $this->assertContains('https://shop.test/static/Vendor_Skin::fonts/manrope.woff2', $this->escaped);
    }

    public function testARemoteFontStylesheetComesWithItsPreconnect(): void
    {
        $url = 'https://fonts.googleapis.com/css2?family=Manrope&display=swap';

        $this->assertSame(
            '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="' . $url . '">',
            $this->assets(fontStylesheet: $url)->skinFonts()
        );
    }

    public function testASkinWithoutFontsEmitsNoFontTags(): void
    {
        $this->assertSame('', $this->assets()->skinFonts());
    }

    /** No modules contributing means no tags, not an empty link. */
    public function testNoModuleStylesheetsMeansNoTags(): void
    {
        $this->assertSame('', $this->assets()->moduleStylesheets());
    }

    /**
     * A module's own bundle, as a module script so it is deferred — which is the whole reason the
     * registration timing works without the module knowing anything about the theme.
     */
    public function testAModuleBundleIsEmittedAsADeferredModuleScript(): void
    {
        $assets = $this->assets(moduleJs: ['Vendor_Behaviour::js/module.js']);

        $this->assertSame(
            '<script type="module" src="https://shop.test/static/Vendor_Behaviour::js/module.js"></script>',
            $assets->moduleScripts()
        );
    }

    /** Ordered by module name, so components register in the same order on every install. */
    public function testModuleBundlesAreEmittedInTheOrderTheRegistryGives(): void
    {
        $assets = $this->assets(moduleJs: ['Acme_First::js/module.js', 'Zed_Last::js/module.js']);

        $this->assertSame(
            '<script type="module" src="https://shop.test/static/Acme_First::js/module.js"></script>'
            . '<script type="module" src="https://shop.test/static/Zed_Last::js/module.js"></script>',
            $assets->moduleScripts()
        );
    }

    /** They survive HMR too: Vite neither builds nor serves them. */
    public function testModuleBundlesAreEmittedInHmrToo(): void
    {
        $assets = $this->assets(
            hmrOrigin: 'http://localhost:5173',
            moduleJs: ['Vendor_Behaviour::js/module.js']
        );

        $this->assertStringContainsString('Vendor_Behaviour::js/module.js', $assets->moduleScripts());
    }

    /** No modules contributing means no tags, not an empty src. */
    public function testNoModuleBundlesMeansNoTags(): void
    {
        $this->assertSame('', $this->assets()->moduleScripts());
    }

    // ── an entry's own stylesheet (#68) ────────────────────────────────────────────────────────

    /**
     * A feature entry that imports CSS gets a <link> beside its <script>. Nothing else can emit
     * it: only the core entry's stylesheet has a route onto the page, so before this a bundle's
     * own CSS simply never arrived.
     */
    public function testAnEntryThatImportsCssGetsItsStylesheet(): void
    {
        $assets = $this->assets(
            manifest: ['ts/catalog.ts' => 'dist/nft-catalog.js'],
            cssPaths: ['ts/catalog.ts' => ['dist/nft-catalog.a1b2.css']]
        );

        $this->assertSame(
            '<link rel="stylesheet" href="https://shop.test/static/dist/nft-catalog.a1b2.css">'
            . '<script type="module" src="https://shop.test/static/dist/nft-catalog.js"></script>',
            $assets->moduleScript('ts/catalog.ts')
        );
    }

    /**
     * And exactly once, however many templates ask for it. `ts/catalog.ts` is emitted by four
     * templates, and a category page carrying a product widget reaches two of them on one render.
     * The script tolerates that — the bundle guards its own registration — but a second <link> is a
     * duplicate download and a second cascade entry.
     */
    public function testAnEntryStylesheetIsEmittedOnlyOncePerRequest(): void
    {
        $manifest = ['ts/catalog.ts' => 'dist/nft-catalog.js'];
        $cssPaths = ['ts/catalog.ts' => ['dist/nft-catalog.a1b2.css']];

        // Two blocks, as two templates would build them, sharing the request's claim log.
        $first = $this->assets(manifest: $manifest, cssPaths: $cssPaths)->moduleScript('ts/catalog.ts');
        $second = $this->assets(manifest: $manifest, cssPaths: $cssPaths)->moduleScript('ts/catalog.ts');

        $this->assertStringContainsString('nft-catalog.a1b2.css', $first);
        $this->assertStringNotContainsString('<link', $second);
        $this->assertStringContainsString('<script type="module"', $second);
    }

    /** An entry with no CSS emits no link, rather than an empty one. */
    public function testAnEntryWithNoCssEmitsNoLink(): void
    {
        $assets = $this->assets(manifest: ['ts/cart.ts' => 'dist/nft-cart.js']);

        $this->assertSame(
            '<script type="module" src="https://shop.test/static/dist/nft-cart.js"></script>',
            $assets->moduleScript('ts/cart.ts')
        );
    }

    /**
     * The head links the core stylesheet and root.phtml then emits the core entry's script tag at
     * the end of the body. The claim keeps the script tag from linking the same stylesheet twice.
     */
    public function testTheCoreStylesheetIsLinkedOnce(): void
    {
        $assets = $this->assets(
            manifest: [
                'css/skins/fylgja/skin.css' => 'dist/fylgja.1a2b.css',
                'ts/core.ts' => 'dist/nft-core.js',
            ],
            cssPaths: ['ts/core.ts' => ['dist/nft-core.9f8e.css']]
        );

        $head = $assets->stylesheets();
        $body = $assets->moduleScript('ts/core.ts');

        $this->assertSame(
            '<link rel="stylesheet" href="https://shop.test/static/dist/nft-core.9f8e.css">',
            $head
        );
        $this->assertStringNotContainsString('nft-core.9f8e.css', $body);
        $this->assertStringNotContainsString('fylgja.1a2b.css', $head . $body);
    }

    /** While the default skin still gets its stylesheet, which the claim must not swallow. */
    public function testTheDefaultSkinStillGetsTheCoreStylesheet(): void
    {
        $assets = $this->assets(cssPaths: ['ts/core.ts' => ['dist/nft-core.9f8e.css']]);

        $this->assertSame(
            '<link rel="stylesheet" href="https://shop.test/static/dist/nft-core.9f8e.css">',
            $assets->stylesheets()
        );
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /** @var list<string> every URL the block handed to the escaper */
    private array $escaped = [];

    /** @var list<string> every entry looked up in the build manifest */
    private array $manifestLookups = [];

    /**
     * Shared across every block this test builds, because that is how it works at runtime: each
     * template creates its own Assets block, and the claim log is what they have in common.
     */
    private ?EmittedStylesheets $emitted = null;

    /**
     * @param array<string, string> $manifest entry => built path
     * @param array<string, list<string>> $cssPaths entry => stylesheet paths
     * @param list<string> $moduleCss asset ids of contributed module stylesheets
     * @param list<string> $moduleNftCss asset ids of contributed NFT-specific module stylesheets
     * @param list<string> $moduleJs asset ids of contributed module bundles
     * @param list<string> $fontPreloads asset ids of the active skin's preloaded fonts
     * @param string $fontStylesheet the active skin's remote font stylesheet
     */
    private function assets(
        array $manifest = [],
        array $cssPaths = [],
        ?string $hmrOrigin = null,
        string $mode = \Magento\Framework\App\State::MODE_PRODUCTION,
        ?\Psr\Log\LoggerInterface $logger = null,
        array $moduleCss = [],
        array $moduleNftCss = [],
        array $moduleJs = [],
        array $fontPreloads = [],
        string $fontStylesheet = ''
    ): Assets {
        $vite = $this->createStub(ViteManifest::class);
        $vite->method('assetPath')->willReturnCallback(
            function (string $entry) use ($manifest): ?string {
                $this->manifestLookups[] = $entry;

                return $manifest[$entry] ?? null;
            }
        );
        $vite->method('cssPaths')->willReturnCallback(
            static fn (string $entry): array => $cssPaths[$entry] ?? []
        );

        $hmr = $this->createStub(ViteHmr::class);
        $hmr->method('isEnabled')->willReturn($hmrOrigin !== null);
        $hmr->method('origin')->willReturn((string) $hmrOrigin);

        $moduleCssRegistry = $this->createStub(ModuleAssetRegistry::class);
        $moduleCssRegistry->method('assetIds')->willReturn($moduleCss);

        $moduleNftCssRegistry = $this->createStub(ModuleAssetRegistry::class);
        $moduleNftCssRegistry->method('assetIds')->willReturn($moduleNftCss);

        $moduleJsRegistry = $this->createStub(ModuleAssetRegistry::class);
        $moduleJsRegistry->method('assetIds')->willReturn($moduleJs);

        // Real, not stubbed: the dedup IS the behaviour under test, and a stub that always says
        // "not claimed" would make every duplicate assertion below pass by construction.
        $emitted = $this->emitted ??= new EmittedStylesheets();

        // `getEscaper()` is untyped on the context, so a bare stub hands back null and every
        // escapeUrl() call fatals. It is stood in for rather than stood up — the real one reaches
        // the object manager, and escaping is Magento's contract, not this block's. What IS this
        // block's is that every URL it prints goes through the escaper at all, which the recorded
        // calls below assert.
        $escaper = $this->createStub(\Magento\Framework\Escaper::class);
        $escaper->method('escapeUrl')->willReturnCallback(
            function (string $url): string {
                $this->escaped[] = $url;

                return $url;
            }
        );

        $appState = $this->createStub(\Magento\Framework\App\State::class);
        $appState->method('getMode')->willReturn($mode);

        $context = $this->createStub(Context::class);
        $context->method('getEscaper')->willReturn($escaper);
        $context->method('getAppState')->willReturn($appState);
        $context->method('getLogger')->willReturn($logger ?? $this->createStub(\Psr\Log\LoggerInterface::class));

        $themeConfig = $this->createStub(ThemeConfig::class);
        $themeConfig->method('fontPreloads')->willReturn($fontPreloads);
        $themeConfig->method('fontStylesheet')->willReturn($fontStylesheet);

        return new class ($context, $vite, $hmr, $moduleCssRegistry, $moduleNftCssRegistry, $moduleJsRegistry, $emitted, $themeConfig) extends Assets {
            /**
             * `getViewFileUrl()` reaches through the asset repository and the whole view layer. What
             * this block decides is WHICH path to hand it, so the URL building is stood in for
             * rather than stood up.
             */
            /**
             * @param array<string, mixed> $params
             */
            public function getViewFileUrl($fileId = null, array $params = [])
            {
                return 'https://shop.test/static/' . $fileId;
            }
        };
    }
}
