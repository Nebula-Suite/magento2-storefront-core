<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Magento\Catalog\Api\Data\ProductInterface;
use Nebula\NftCore\Model\Skin\Registry as SkinRegistry;
use Nebula\NftCore\Model\Variant\Registry as VariantRegistry;
use Nebula\NftCore\ViewModel\ThemeConfig;

/**
 * Which skin the storefront wears, and which template each component renders from.
 *
 * The colour half of this view model is covered by `ThemeConfigColorTest`, written after three brand
 * colours were stored without a `#` and every primary button on the site became invisible. This is
 * the other half, and its failure is quieter: a variant key that does not resolve renders a template
 * that is not there, and a skin key left behind by an uninstalled module silently drops every token
 * override the store was relying on.
 *
 * The variant precedence is the piece worth stating, because it has three levels and each exists for
 * a different party. **An explicit admin selection wins**; failing that, the **active skin's** choice
 * applies; failing that, the **registry default**. That order is what lets a skin restyle components
 * wholesale without overriding a decision a merchant made by hand — and every level is validated
 * against the registry, so a stale value falls through to the next rather than rendering nothing.
 *
 * `cssVarDeclarations()` has the mirror-image rule: skin tokens are emitted first and brand colours
 * last, because later declarations win in CSS. A merchant's explicit colour therefore beats the
 * skin's, which is the same precedence as the variants, expressed the other way round.
 */
class ThemeConfigSkinTest extends TestCase
{
    private const SKIN = 'nebula_nft/skin/active';
    private const HEADER = 'nebula_nft/components/header_variant';
    private const CARD = 'nebula_nft/components/card_variant';
    private const GALLERY = 'nebula_nft/components/gallery_variant';

    /** The shipped manifests live in the theme package, which is a sibling of this one. */
    private const SKINS_DIR = __DIR__ . '/../../../magento2-theme-frontend-nft/Magento_Theme/templates/skins';
    private const GALLERY_DIR = __DIR__ . '/../../../magento2-theme-frontend-nft/Magento_Theme/templates/variants/gallery';

    /**
     * What the theme ships, in the shape the registry reports it: `default` flagged while
     * Midnight sorts first. Ordered that way on purpose — a resolution that returned the first key
     * rather than the flagged one would pass a fixture where they coincide.
     *
     * @var array<string, array<string, mixed>>
     */
    private const SHIPPED = [
        'midnight' => ['key' => 'midnight', 'default' => false],
        'default' => ['key' => 'default', 'default' => true],
    ];

    // ── the active skin ────────────────────────────────────────────────────────────────────────

    public function testTheConfiguredSkinIsTheActiveOne(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'shopify'],
            skins: ['shopify' => ['key' => 'shopify', 'label' => 'Shopify']]
        );

        $this->assertSame('shopify', $config->activeSkin()['key']);
    }

    /**
     * A key the registry does not know can no longer be honoured: the skin module was uninstalled
     * and the config row left behind. The store falls back to the registry default rather than to
     * no skin, so it keeps a complete token set.
     */
    public function testASkinWhoseModuleWasUninstalledFallsBackToTheDefault(): void
    {
        $config = $this->themeConfig([self::SKIN => 'gone'], skins: self::SHIPPED);

        $this->assertSame('default', $config->activeSkin()['key']);
    }

    /**
     * Resolved once. Every component variant getter consults the active skin, and a page renders
     * several — re-reading config per call would turn one lookup into a dozen.
     */
    public function testTheActiveSkinIsResolvedOncePerRequest(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'variants' => ['header' => 'centred']]],
            variants: ['header' => ['centred', 'left']]
        );

        $config->activeSkin();
        $config->headerVariant();
        $config->footerVariant();

        $this->assertSame(1, $this->skinLookups);
    }

    /**
     * An empty key is one registry question, and it used to be none. Nothing stored is the
     * commonest state — no store has a skin until someone picks one — so `''` was answered here
     * rather than looked up on every page. That shortcut is what made the manifest flag
     * unreachable: the answer is not known at this call site, only in the registry.
     */
    public function testAnEmptyKeyResolvesThroughTheRegistry(): void
    {
        $config = $this->themeConfig([], skins: self::SHIPPED);

        $config->activeSkin();
        $config->activeSkin();

        $this->assertSame('default', $config->activeSkin()['key']);
        $this->assertSame(1, $this->skinLookups, 'resolved once, then memoised');
    }

    /** And "no skin" is remembered as an answer rather than re-asked every time. */
    public function testResolvingToNoSkinIsAlsoRemembered(): void
    {
        $config = $this->themeConfig([]);

        $config->activeSkin();
        $config->activeSkin();

        $this->assertSame(1, $this->configReads[self::SKIN] ?? 0);
    }

    // ── the shipped default ────────────────────────────────────────────────────────────────────

    /**
     * A fresh install wears the manifest flagged `default`. This is the whole of the shipped
     * choice: there is no second place to change it.
     */
    public function testAnUnconfiguredStoreWearsTheDefaultManifest(): void
    {
        $config = $this->themeConfig([], skins: self::SHIPPED);

        $this->assertSame('default', $config->activeSkin()['key']);
    }

    /**
     * And a merchant who picked the other one keeps it. This is the half that broke last time, and
     * it breaks in the direction nobody notices: the page still renders, in a skin the merchant
     * did not choose, with the config row they saved sitting there looking honoured.
     */
    public function testAStoredChoiceBeatsTheShippedDefault(): void
    {
        $config = $this->themeConfig([self::SKIN => 'midnight'], skins: self::SHIPPED);

        $this->assertSame('midnight', $config->activeSkin()['key']);
    }

    /** Storing the default's own key is the same answer by the other route. */
    public function testStoringTheDefaultsKeyResolvesToIt(): void
    {
        $config = $this->themeConfig([self::SKIN => 'default'], skins: self::SHIPPED);

        $this->assertSame('default', $config->activeSkin()['key']);
    }

    /**
     * Everything above is a pure function of what the registry reports, and a stub flags whatever
     * the fixture says. This reads the shipped files, so it is the only assertion here that can
     * tell a correct resolution from a correct install.
     *
     * Exactly one manifest, because `Registry::default()` returns the first flagged one in sort
     * order: a second flag would not error, it would just make the answer depend on `order`.
     */
    public function testTheThemeShipsExactlyOneDefaultManifest(): void
    {
        $files = glob(self::SKINS_DIR . '/*.json');
        self::assertNotEmpty($files, 'No skin manifests found at ' . self::SKINS_DIR);

        $flagged = [];
        foreach ($files as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            self::assertIsArray($manifest, basename($file) . ' does not parse.');
            if (!empty($manifest['default'])) {
                $flagged[] = (string) $manifest['key'];
            }
        }

        $this->assertSame(['default'], $flagged);
    }

    /**
     * The same trap as the component variants, one config path over. A default for the skin path
     * in `etc/config.xml` would look like it worked — the storefront would come up on Fylgja — and
     * it would make every merchant's explicit choice indistinguishable from the shipped one at the
     * `getValue()` call site, which is where the previous two months of silence came from.
     */
    public function testTheModuleShipsNoDefaultForTheSkinPath(): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../etc/config.xml');
        self::assertNotFalse($xml, 'etc/config.xml does not parse.');

        $found = $xml->xpath('/config/default/nebula_nft/skin/active');

        $this->assertSame(
            [],
            $found ?: [],
            'A default for the skin path makes a merchant\'s choice unreachable: getValue() cannot '
            . 'tell it apart from the shipped value. The shipped default belongs in the skin '
            . "manifest's `default` flag, which Registry::default() already returns."
        );
    }

    // ── the variant precedence ─────────────────────────────────────────────────────────────────

    /** A merchant's explicit choice wins over everything, which is the point of the order. */
    public function testAnExplicitAdminChoiceWins(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base', self::HEADER => 'left'],
            skins: ['base' => ['key' => 'base', 'variants' => ['header' => 'centred']]],
            variants: ['header' => ['centred', 'left', 'minimal']]
        );

        $this->assertSame('left', $config->headerVariant());
    }

    /** With no explicit choice, the skin's selection applies — this is how a skin restyles. */
    public function testTheSkinsSelectionAppliesWhenTheMerchantHasNotChosen(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'variants' => ['header' => 'centred']]],
            variants: ['header' => ['centred', 'left', 'minimal']]
        );

        $this->assertSame('centred', $config->headerVariant());
    }

    /** And with neither, the registry's own default — which is what an unconfigured store gets. */
    public function testTheRegistryDefaultIsTheLastResort(): void
    {
        $config = $this->themeConfig([], variants: ['header' => ['centred', 'left']]);

        $this->assertSame('centred', $config->headerVariant());
    }

    /**
     * Every level is validated against the registry, and an invalid one falls through to the next
     * rather than being used. A stored key whose variant module was uninstalled would otherwise
     * render a template that is not there — a blank component with nothing in the log.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $skin
     */
    #[DataProvider('staleValueProvider')]
    public function testAStaleValueFallsThroughToTheNextLevel(array $config, array $skin, string $expected): void
    {
        $themeConfig = $this->themeConfig(
            $config + [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base'] + $skin],
            variants: ['header' => ['centred', 'left']]
        );

        $this->assertSame($expected, $themeConfig->headerVariant());
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string}>
     */
    public static function staleValueProvider(): array
    {
        return [
            'the admin choice is stale, so the skin decides' => [
                [self::HEADER => 'gone'],
                ['variants' => ['header' => 'left']],
                'left',
            ],
            'both are stale, so the default decides' => [
                [self::HEADER => 'gone'],
                ['variants' => ['header' => 'also-gone']],
                'centred',
            ],
            'the skin names a variant for another component only' => [
                [],
                ['variants' => ['footer' => 'left']],
                'centred',
            ],
            'the skin has no variants block at all' => [[], [], 'centred'],
        ];
    }

    /**
     * The precedence above is a pure function of what `getValue()` returns, and every test of it
     * passes a fixture that returns null for an unset path. Production did not: from 2026-07-14
     * until 2026-09-09 `etc/config.xml` shipped a default for all four component paths, and
     * `scopeConfig->getValue()` hands a config.xml default back as an ordinary stored value. The
     * first branch therefore always matched, the skin branch was dead code, and a skin manifest's
     * `variants` block did nothing on any install while every test on this page stayed green.
     *
     * So this reads the shipped file. It is the only assertion here that can see the difference
     * between a correct function and a correct page.
     */
    #[DataProvider('componentPathProvider')]
    public function testTheModuleShipsNoDefaultForAComponentVariant(string $node): void
    {
        $xml = simplexml_load_file(__DIR__ . '/../../etc/config.xml');
        self::assertNotFalse($xml, 'etc/config.xml does not parse.');

        $found = $xml->xpath('/config/default/nebula_nft/components/' . $node);

        $this->assertSame(
            [],
            $found ?: [],
            "A default for $node makes the skin's own choice unreachable: getValue() cannot tell it "
            . 'apart from a merchant selecting the same key by hand. The shipped default belongs in '
            . "the variant manifest's `default` flag, which Registry::default() already returns."
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function componentPathProvider(): array
    {
        return [
            'header' => ['header_variant'],
            'menu' => ['menu_variant'],
            'footer' => ['footer_variant'],
            'card' => ['card_variant'],
            'gallery' => ['gallery_variant'],
            'pdp-details' => ['pdp_details_variant'],
        ];
    }

    /**
     * Each component reads its own config path AND its own variant type. Every admin value below is
     * set and distinct, because a getter reading a neighbour's path resolves to the same answer as
     * long as both are unset — which is what a half-configured fixture would have hidden.
     */
    public function testEachComponentReadsItsOwnSettingAndItsOwnType(): void
    {
        $config = $this->themeConfig(
            [
                self::HEADER => 'left',
                'nebula_nft/components/footer_variant' => 'inline',
                'nebula_nft/components/menu_variant' => 'simple',
                self::CARD => 'compact',
                self::GALLERY => 'stack',
                'nebula_nft/components/pdp_details_variant' => 'jump',
            ],
            variants: [
                'header' => ['centred', 'left'],
                'footer' => ['stacked', 'inline'],
                'menu' => ['mega', 'simple'],
                'card' => ['roomy', 'compact'],
                'gallery' => ['rail', 'stack'],
                'pdp-details' => ['tabs', 'jump'],
            ]
        );

        $this->assertSame('left', $config->headerVariant());
        $this->assertSame('inline', $config->footerVariant());
        $this->assertSame('simple', $config->menuVariant());
        $this->assertSame('compact', $config->cardVariant());
        $this->assertSame('stack', $config->galleryVariant());
        $this->assertSame('jump', $config->pdpDetailsVariant());
    }

    /** And a skin restyling one component leaves the others on their own defaults. */
    public function testASkinRestylingOneComponentLeavesTheOthersAlone(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'variants' => ['header' => 'left']]],
            variants: ['header' => ['centred', 'left'], 'footer' => ['stacked', 'inline']]
        );

        $this->assertSame('left', $config->headerVariant(), 'from the skin');
        $this->assertSame('stacked', $config->footerVariant(), 'from the registry default');
    }

    /** A component type with no variants registered answers empty rather than a made-up key. */
    public function testAComponentWithNoVariantsAtAllAnswersEmpty(): void
    {
        $this->assertSame('', $this->themeConfig([])->headerVariant());
    }

    /**
     * The gallery layout resolves store > skin > default like the other components, and a key
     * whose layout is gone falls to the next level instead of naming a modifier nothing styles.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $skin
     */
    #[DataProvider('galleryPrecedenceProvider')]
    public function testTheGalleryLayoutPrecedence(array $config, array $skin, string $expected): void
    {
        $themeConfig = $this->themeConfig(
            $config + [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base'] + $skin],
            variants: ['gallery' => ['rail', 'slider', 'stack']]
        );

        $this->assertSame($expected, $themeConfig->galleryVariant());
    }

    /**
     * The template reads a layout's settings from the manifest of the key that won, so a skin's
     * choice brings its `sizes` along and not the default's.
     */
    public function testTheGalleryLayoutIsTheManifestOfTheResolvedKey(): void
    {
        $themeConfig = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'variants' => ['gallery' => 'stack']]],
            variants: ['gallery' => ['rail', 'stack']]
        );

        $this->assertSame('stack', $themeConfig->galleryLayout()['key'] ?? null);
    }

    public function testWithoutNftProTheProductDoesNotChangeTheLayout(): void
    {
        $themeConfig = $this->themeConfig(
            [self::GALLERY => 'stack'],
            variants: ['gallery' => ['rail', 'stack']]
        );

        $this->assertSame('stack', $themeConfig->galleryVariant($this->createStub(ProductInterface::class)));
    }

    public function testNoGalleryLayoutsAnswersAnEmptyManifest(): void
    {
        $this->assertSame([], $this->themeConfig([])->galleryLayout());
    }

    /**
     * A `sizes` value is media conditioned entries followed by one bare length.
     *
     * @param mixed $sizes
     * @param string $label
     */
    private function assertWellFormedSizes(mixed $sizes, string $label): void
    {
        self::assertIsString($sizes, $label);
        $entries = [];
        $depth = 0;
        $current = '';
        foreach (str_split($sizes) as $char) {
            $depth += $char === '(' ? 1 : ($char === ')' ? -1 : 0);
            if ($char === ',' && $depth === 0) {
                $entries[] = trim($current);
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $entries[] = trim($current);
        self::assertSame(0, $depth, $label . ' has unbalanced parentheses');
        $length = '(?:\d+(?:\.\d+)?(?:px|rem|vw)|(?:calc|min|max|clamp)\(.+\))';
        $bare = array_pop($entries);
        self::assertMatchesRegularExpression('/^' . $length . '$/', $bare, $label . ' must end in a bare length');
        self::assertNotEmpty($entries, $label . ' needs at least one media condition');
        foreach ($entries as $entry) {
            self::assertMatchesRegularExpression(
                '/^\(min-width: [\d.]+rem\) ' . $length . '$/',
                $entry,
                $label . ': ' . $entry
            );
        }
    }

    /**
     * `mobile` picks one of the two narrow behaviours in the gallery template and `sizes` lands
     * verbatim on every slide, so a typo in either renders a layout that looks right on desktop.
     */
    public function testShippedGalleryLayoutSettingsAreUsable(): void
    {
        foreach (glob(self::GALLERY_DIR . '/*.json') ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            self::assertContains($manifest['mobile'] ?? 'thumbs', ['thumbs', 'slider'], basename($file));
            if (isset($manifest['sizes'])) {
                $this->assertWellFormedSizes($manifest['sizes'], basename($file));
            }
            if (isset($manifest['stacked'])) {
                self::assertIsBool($manifest['stacked'], basename($file));
            }
        }
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string}>
     */
    public static function galleryPrecedenceProvider(): array
    {
        return [
            'the store choice beats the skin' => [
                [self::GALLERY => 'stack'],
                ['variants' => ['gallery' => 'slider']],
                'stack',
            ],
            'the skin decides when the store has not chosen' => [
                [],
                ['variants' => ['gallery' => 'slider']],
                'slider',
            ],
            'the default decides when neither has' => [[], [], 'rail'],
            'an unknown store key falls to the skin' => [
                [self::GALLERY => 'gone'],
                ['variants' => ['gallery' => 'slider']],
                'slider',
            ],
            'unknown keys at both levels fall to the default' => [
                [self::GALLERY => 'gone'],
                ['variants' => ['gallery' => 'also-gone']],
                'rail',
            ],
        ];
    }

    /**
     * `rail` is the layout the PDP rendered before the gallery became a variant type, so it must
     * stay the one shipped default: a second flag would make the answer depend on `order`.
     */
    public function testTheThemeShipsRailAsTheOnlyDefaultGalleryLayout(): void
    {
        $files = glob(self::GALLERY_DIR . '/*.json');
        self::assertNotEmpty($files, 'No gallery manifests found at ' . self::GALLERY_DIR);

        $flagged = [];
        foreach ($files as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);
            self::assertIsArray($manifest, basename($file) . ' does not parse.');
            self::assertSame(basename($file, '.json'), $manifest['key'] ?? null);
            if (!empty($manifest['default'])) {
                $flagged[] = (string) $manifest['key'];
            }
        }

        $this->assertSame(['rail'], $flagged);
    }

    // ── dark mode ──────────────────────────────────────────────────────────────────────────────

    /**
     * The stored value becomes a class on `<html>`, so an unrecognised one is a mode nothing styles.
     * Light is the fallback because it is what the theme is designed in.
     *
     * @param mixed $stored
     */
    #[DataProvider('darkModeProvider')]
    public function testTheDarkModeDefaultIsOneOfThreeOrLight(mixed $stored, string $expected): void
    {
        $config = $this->themeConfig(['nebula_nft/appearance/dark_mode_default' => $stored]);

        $this->assertSame($expected, $config->darkModeDefault());
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function darkModeProvider(): array
    {
        return [
            'light' => ['light', 'light'],
            'dark' => ['dark', 'dark'],
            'auto, which follows the device' => ['auto', 'auto'],
            'nothing configured' => [null, 'light'],
            'a value nothing styles' => ['sepia', 'light'],
            'the wrong case' => ['Dark', 'light'],
        ];
    }

    #[DataProvider('toggleProvider')]
    public function testTheToggleIsShownOnlyWhenItIsSwitchedOn(mixed $stored, bool $expected): void
    {
        $config = $this->themeConfig(['nebula_nft/appearance/dark_mode_toggle' => $stored]);

        $this->assertSame($expected, $config->showToggle());
    }

    /**
     * @return array<string, array{0: mixed, 1: bool}>
     */
    public static function toggleProvider(): array
    {
        return [
            'switched on' => ['1', true],
            'switched off' => ['0', false],
            'never configured' => [null, false],
        ];
    }

    // ── the emitted custom properties ──────────────────────────────────────────────────────────

    /**
     * A merchant's brand colour beats the skin's token of the same name. Both sources merge into
     * one map, so the skin's value is replaced rather than written first and overridden by CSS.
     */
    public function testAMerchantsBrandColourBeatsTheSkinsToken(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base', 'nebula_nft/appearance/primary_color' => '#0c640d'],
            skins: ['base' => ['key' => 'base', 'tokens' => ['--color-primary' => '#ff0000']]]
        );

        $declarations = explode(';', $config->cssVarDeclarations());

        $this->assertSame('#0c640d', $config->rootVariables()['color-primary']);
        $this->assertContains('--color-primary:#0c640d', $declarations);
        $this->assertNotContains('--color-primary:#ff0000', $declarations);
    }

    /**
     * The admin background colour is the light page background only: dark mode keeps the skin's
     * own dark half, not the theme's navy default.
     */
    public function testTheAdminBackgroundKeepsTheSkinsDarkBackground(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base', 'nebula_nft/appearance/background_color' => 'F0F1E5'],
            skins: ['base' => ['key' => 'base', 'tokens' => ['--color-bg' => 'light-dark(#fcfaf7, #1b1418)']]]
        );

        $this->assertSame('light-dark(#F0F1E5, #1b1418)', $config->rootVariables()['color-bg']);
    }

    public function testASkinWithOneBackgroundForBothModesLeavesTheThemeDarkDefault(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base', 'nebula_nft/appearance/background_color' => '#f0f1e5'],
            skins: ['base' => ['key' => 'base', 'tokens' => ['--color-bg' => '#f5f4ef']]]
        );

        $this->assertSame('light-dark(#f0f1e5, #0b0f19)', $config->rootVariables()['color-bg']);
    }

    /**
     * Declared fonts become the font tokens, ahead of the skin's own tokens: a skin that still sets
     * a font token by hand (the interim before it declares `fonts`) keeps the value it set.
     */
    public function testDeclaredFontsBecomeTokensAndAHandSetTokenWins(): void
    {
        $config = $this->themeConfig([self::SKIN => 'studio'], skins: ['studio' => ['key' => 'studio',
            'tokens' => ['--font-accent' => 'Georgia, serif'],
            'fonts' => ['roles' => [
                'body' => ['family' => 'Manrope', 'fallbacks' => ['sans-serif'], 'preload' => ['A_B::fonts/m.woff2']],
                'accent' => ['family' => 'Cormorant Garamond', 'fallbacks' => [], 'preload' => ['A_B::fonts/m.woff2', 'A_B::fonts/c.woff2']],
            ], 'stylesheet' => ''],
        ]]);

        $this->assertSame(
            '--font-body:Manrope, sans-serif;--font-accent:Georgia, serif',
            $config->cssVarDeclarations()
        );
        $this->assertSame(['A_B::fonts/m.woff2', 'A_B::fonts/c.woff2'], $config->fontPreloads());
        $this->assertSame('', $config->fontStylesheet());
    }

    /** A downloaded font with a fallback face names that face between itself and the declared fallbacks. */
    public function testTheFallbackFaceFollowsTheFamilyInTheStack(): void
    {
        $config = $this->themeConfig([self::SKIN => 'studio'], skins: ['studio' => ['key' => 'studio',
            'fonts' => ['roles' => [
                'body' => ['family' => 'Manrope', 'fallbacks' => ['system-ui', 'sans-serif'], 'preload' => [],
                    'download' => ['provider' => 'fontsource', 'weights' => [400], 'styles' => ['normal'], 'subsets' => ['latin'], 'fallback' => true]],
                'heading' => ['family' => 'Pacifico', 'fallbacks' => ['cursive'], 'preload' => [],
                    'download' => ['provider' => 'fontsource', 'weights' => [400], 'styles' => ['normal'], 'subsets' => ['latin'], 'fallback' => false]],
            ], 'stylesheet' => ''],
        ]]);

        $this->assertSame(
            '--font-body:Manrope, Manrope fallback, system-ui, sans-serif;--font-heading:Pacifico, cursive',
            $config->cssVarDeclarations()
        );
    }

    /** A skin without `fonts`, including one cached before the key existed, emits no font token or link. */
    public function testASkinWithoutFontsLeavesFontsAlone(): void
    {
        $config = $this->themeConfig([self::SKIN => 'base'], skins: ['base' => ['key' => 'base']]);

        $this->assertSame('', $config->cssVarDeclarations());
        $this->assertSame([], $config->fontPreloads());
        $this->assertSame('', $config->fontStylesheet());
    }

    /** A skin's tokens are emitted whether or not any brand colour is set. */
    public function testASkinsTokensAreEmittedOnTheirOwn(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'tokens' => ['--radius-lg' => '1rem', '--color-fg' => '#111']]]
        );

        $this->assertSame('--radius-lg:1rem;--color-fg:#111', $config->cssVarDeclarations());
    }

    /**
     * A token name that is not a custom property is dropped. Manifests are developer-authored, so
     * this is defence in depth rather than a live threat — but the value lands in an inline style
     * attribute, and that is not a place to find out.
     *
     * @param string $name
     */
    #[DataProvider('badTokenNameProvider')]
    public function testATokenNameThatIsNotACustomPropertyIsDropped(string $name): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'tokens' => [$name => '1rem', '--radius-lg' => '1rem']]]
        );

        $this->assertSame('--radius-lg:1rem', $config->cssVarDeclarations());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function badTokenNameProvider(): array
    {
        return [
            'a plain property' => ['color'],
            'one dash short' => ['-radius-lg'],
            'one that closes the attribute' => ['--radius" onload="alert(1)'],
            'one with a space in it' => ['--radius lg'],
            'an empty name' => [''],
        ];
    }

    /**
     * A hostile token value cannot leave the declaration it is written into. The whole map lands in
     * an inline `style` attribute on `<html>`, so a quote or a semicolon surviving would be a second
     * declaration — or a second attribute — that nobody wrote.
     *
     * @param string $value
     */
    #[DataProvider('hostileTokenValueProvider')]
    public function testATokenValueCannotLeaveItsDeclaration(string $value): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'tokens' => ['--x' => $value]]]
        );

        $emitted = $config->cssVarDeclarations();

        foreach (['"', "'", ';', '<', '>', ':'] as $breakout) {
            $this->assertStringNotContainsString(
                $breakout,
                substr($emitted, strlen('--x:')),
                'A ' . $breakout . ' in the value would end the declaration.'
            );
        }
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function hostileTokenValueProvider(): array
    {
        return [
            'a closed attribute' => ['red" onload="alert(1)'],
            'a second declaration' => ['red;position:fixed'],
            'a tag' => ['"><script>alert(1)</script>'],
            'a closed attribute after maths' => ['calc(1px + 2px)" onload="alert(1)'],
            'a breakout after multiplication' => ['calc(2 * 1rem)" onload="alert(1)'],
            'a declaration after multiplication' => ['calc(2 * 1rem);position:fixed'],
            'a tag inside maths' => ['calc(2 * 1rem + <script>alert(1)</script>)'],
        ];
    }

    /**
     * `/` and `*` are both allowed, so a comment opener could survive inside maths and comment out the
     * rest of the style attribute.
     *
     * @param string $value
     */
    #[DataProvider('commentTokenValueProvider')]
    public function testACommentDelimiterNeverSurvives(string $value): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'tokens' => ['--x' => $value]]]
        );

        $emitted = $config->cssVarDeclarations();

        $this->assertStringNotContainsString('/*', $emitted);
        $this->assertStringNotContainsString('*/', $emitted);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function commentTokenValueProvider(): array
    {
        return [
            'an opener in maths' => ['calc(1px /* 2px)'],
            'a closer in maths' => ['calc(1px */ 2px)'],
            'a pair in maths' => ['calc(1px /* x */ + 2px)'],
            'an opener outside maths' => ['red /* blue'],
            'a nested opener' => ['calc(1px //** 2px)'],
            'an opener rejoined by a dropped plus' => ['red /+* blue'],
        ];
    }

    /**
     * Size tokens add inside their maths, `clamp(2rem, 1.2rem + 2vw, 2.8rem)`, so a `+` there must
     * survive. Stripping it left `1.2rem  2vw`, an invalid value, and the token silently fell back
     * to unset.
     *
     * @param string $value
     */
    #[DataProvider('mathTokenValueProvider')]
    public function testOperatorsInsideCssMathSurvive(string $value): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'tokens' => ['--x' => $value]]]
        );

        $this->assertSame('--x:' . $value, $config->cssVarDeclarations());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function mathTokenValueProvider(): array
    {
        return [
            'clamp' => ['clamp(2rem, 1.2rem + 2vw, 2.8rem)'],
            'calc' => ['calc(100% + 1rem)'],
            'min and max' => ['min(50vw + 1rem, max(20rem, 10vw + 2rem))'],
            'a bracketed term' => ['calc((1rem + 2px) / 2)'],
            'a var() inside the sum' => ['calc(var(--gap) + 1px)'],
            'an upper-case function' => ['CALC(1px + 1rem)'],
            'a product' => ['calc(2 * 1rem)'],
            'a product in clamp' => ['clamp(1rem, 2 * 1rem, 3rem)'],
            'a quotient' => ['calc(100% / 3)'],
            'a bracketed product' => ['calc((1rem + 2px) * 2)'],
            'a product with var()' => ['calc(var(--gap) * 1.5)'],
        ];
    }

    /**
     * Outside maths a `+` or `*` is no part of a CSS value, so it is still stripped.
     *
     * @param string $value
     * @param string $expected
     */
    #[DataProvider('strayOperatorProvider')]
    public function testAnOperatorOutsideCssMathIsStripped(string $value, string $expected): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'tokens' => ['--x' => $value]]]
        );

        $this->assertSame('--x:' . $expected, $config->cssVarDeclarations());
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function strayOperatorProvider(): array
    {
        return [
            'a bare value' => ['+1rem', '1rem'],
            'a var() name' => ['var(--a+b)', 'var(--ab)'],
            'a var() inside calc' => ['calc(var(--a+b) + 1px)', 'calc(var(--ab) + 1px)'],
            'a function that is not maths' => ['minmax(1rem+2px, 1fr)', 'minmax(1rem2px, 1fr)'],
            'after the maths closes' => ['calc(1px + 2px) +3px', 'calc(1px + 2px) 3px'],
            'an unbalanced close' => [') + calc(1px + 2px)', ')  calc(1px + 2px)'],
            'a bare star' => ['2*1rem', '21rem'],
            'a star in a var() name' => ['calc(var(--a*b) * 2)', 'calc(var(--ab) * 2)'],
            'a star in a function that is not maths' => ['minmax(1rem*2, 1fr)', 'minmax(1rem2, 1fr)'],
            'a star after the maths closes' => ['calc(1px * 2) *3px', 'calc(1px * 2) 3px'],
        ];
    }

    /** And a value with nothing usable left emits no declaration rather than an empty one. */
    #[DataProvider('emptyTokenValueProvider')]
    public function testATokenWithNoUsableValueIsDropped(string $value): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'tokens' => ['--bad' => $value, '--good' => '1rem']]]
        );

        $this->assertSame('--good:1rem', $config->cssVarDeclarations());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function emptyTokenValueProvider(): array
    {
        return [
            'an empty string' => [''],
            'whitespace' => ['   '],
            'nothing but punctuation the sanitiser strips' => ['";:<>{}'],
        ];
    }

    /** A tokens block that is not a map is no tokens rather than a walk over a string. */
    public function testATokensBlockThatIsNotAMapIsIgnored(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'tokens' => '--color-primary:#fff']]
        );

        $this->assertSame('', $config->cssVarDeclarations());
    }

    /** Nothing configured anywhere emits nothing, so no override reaches `<html>` at all. */
    public function testAnUnconfiguredStoreEmitsNoOverrideAtAll(): void
    {
        $this->assertSame('', $this->themeConfig([])->cssVarDeclarations());
    }

    // ── layout flags ───────────────────────────────────────────────────────────────────────────

    /** A skin's flags reach `<html>` as attribute name and value, so both must be plain words. */
    public function testOnlyFlagsMadeOfAttributeSafeWordsAreKept(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'flags' => [
                'grid-tile-band' => 'columns',
                'facts' => 'boxed-2',
                'monochromeFooterLogo' => true,
                'pdp-details' => 'Panel',
                'x" onload="alert(1)' => 'on',
                'spotlight' => 'flush" onload="alert(1)',
                'empty' => '',
                '-leading' => 'dash',
            ]]]
        );

        $this->assertSame(['grid-tile-band' => 'columns', 'facts' => 'boxed-2'], $config->skinFlags());
    }

    public function testAFlagWithATrailingNewlineIsDropped(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'flags' => [
                "newline-value" => "columns\n",
                "newline-name\n" => 'columns',
                'plain' => 'columns',
            ]]]
        );

        $this->assertSame(['plain' => 'columns'], $config->skinFlags());
    }

    public function testNoSkinOrNoFlagsBlockMeansNoFlags(): void
    {
        $this->assertSame([], $this->themeConfig([])->skinFlags());
        $this->assertSame([], $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'flags' => 'grid-tile-band']]
        )->skinFlags());
    }

    public function testMenuPanelReadsTheSkinFlags(): void
    {
        $config = $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'flags' => [
                'menu-panel' => 'editorial',
                'menu-panel-story' => 'card',
            ]]]
        );

        $this->assertSame(['style' => 'editorial', 'story' => true], $config->menuPanel());
    }

    public function testMenuPanelKeepsTheMosaicWithoutAKnownStyle(): void
    {
        $this->assertSame(['style' => '', 'story' => false], $this->themeConfig([])->menuPanel());
        $this->assertSame(['style' => '', 'story' => false], $this->themeConfig(
            [self::SKIN => 'base'],
            skins: ['base' => ['key' => 'base', 'flags' => ['menu-panel' => 'tiles', 'menu-panel-story' => 'yes']]]
        )->menuPanel());
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    private int $skinLookups = 0;

    /** @var array<string, int> */
    private array $configReads = [];

    /**
     * @param array<string, mixed> $config
     * @param array<string, array<string, mixed>> $skins
     * @param array<string, list<string>> $variants type => keys, the first being the default
     */
    private function themeConfig(
        array $config,
        array $skins = [],
        array $variants = []
    ): ThemeConfig {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            function (string $path, string $scope = 'default', mixed $scopeCode = null) use ($config): mixed {
                $this->configReads[$path] = ($this->configReads[$path] ?? 0) + 1;

                return $config[$path] ?? null;
            }
        );
        $scopeConfig->method('isSetFlag')->willReturnCallback(
            static fn (string $path): bool => (bool) ($config[$path] ?? false)
        );

        $skinRegistry = $this->createStub(SkinRegistry::class);
        $skinRegistry->method('get')->willReturnCallback(
            function (string $key) use ($skins): ?array {
                $this->skinLookups++;

                return $skins[$key] ?? null;
            }
        );
        // Mirrors the real Registry::default(): the flagged manifest, else the first, else none.
        $skinRegistry->method('default')->willReturnCallback(
            static function () use ($skins): string {
                foreach ($skins as $key => $manifest) {
                    if (!empty($manifest['default'])) {
                        return (string) $key;
                    }
                }

                return (string) (array_key_first($skins) ?? '');
            }
        );

        $variantRegistry = $this->createStub(VariantRegistry::class);
        $variantRegistry->method('keys')->willReturnCallback(
            static fn (string $type): array => $variants[$type] ?? []
        );
        $variantRegistry->method('default')->willReturnCallback(
            static fn (string $type): string => $variants[$type][0] ?? ''
        );
        $variantRegistry->method('get')->willReturnCallback(
            static fn (string $type, string $key): ?array => in_array($key, $variants[$type] ?? [], true)
                ? ['key' => $key, 'type' => $type]
                : null
        );

        return new ThemeConfig($scopeConfig, $variantRegistry, $skinRegistry);
    }
}
