<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\ViewModel\ThemeConfig;

/**
 * The brand colours, on their way from a free-text config field to a CSS custom property on
 * `<html>`.
 *
 * WHY THIS EXISTS
 *
 * On 2026-08-14 a store's three brand colours were stored as `0C640D`, `527BCB` and `ED9702` —
 * hex with the `#` left off, which is what a merchant types into a field labelled "Primary Brand
 * Color" whose comment shows `#1d4ed8`. The sanitiser passed all three through unchanged, because
 * it answers "can this break out of the style attribute" and not "is this a colour".
 *
 * The result was not one wrong colour. An invalid `--color-primary` made `bg-primary` compute to
 * transparent; `contrastColor()` could not parse it either and fell back to white; and
 * `--color-primary-hover` and `--color-accent` are both derived from that token with `color-mix()`
 * and `oklch(from ...)`, so they went with it. Every primary button on the storefront was white
 * text on a transparent background — present, clickable, invisible. The login page was reported as
 * "bad UI/UX"; it was actually a page with no visible submit button.
 *
 * THE PROPERTY THIS FILE PINS
 *
 * An invalid token is worse than no token. With nothing emitted, the skin's own value applies and
 * the button is visible in the wrong colour; with something invalid emitted, the button and
 * everything derived from it disappear. So: repair what is unambiguous, drop what is not, and never
 * emit a value a browser cannot use.
 */
class ThemeConfigColorTest extends TestCase
{
    /**
     * The bug, as a test. A bare hex is what merchants actually type, and it is unambiguous, so it
     * is repaired rather than rejected.
     *
     * @param string $configured
     */
    #[DataProvider('bareHexProvider')]
    public function testABareHexIsRepairedRatherThanEmittedAsIs(string $configured, string $expected): void
    {
        $declarations = $this->declarationsFor($configured);

        $this->assertSame($expected, $declarations['--color-primary'] ?? null);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function bareHexProvider(): array
    {
        return [
            // The three values found on the live store.
            'the primary that broke the login page' => ['0C640D', '#0C640D'],
            'the secondary' => ['527BCB', '#527BCB'],
            'the tertiary' => ['ED9702', '#ED9702'],
            'lower case' => ['0c640d', '#0c640d'],
            'three digits' => ['fff', '#fff'],
            'four digits, with alpha' => ['fff8', '#fff8'],
            'eight digits, with alpha' => ['0C640DCC', '#0C640DCC'],
            'padded, as a paste leaves it' => ['  0C640D  ', '#0C640D'],
        ];
    }

    /**
     * A colour that already says what it is passes through untouched. The field documents
     * `oklch(...)`, and pointing at another of the theme's tokens is a supported case.
     *
     * @param string $configured
     */
    #[DataProvider('alreadyValidProvider')]
    public function testAColourThatIsAlreadyValidIsLeftAlone(string $configured): void
    {
        $this->assertSame($configured, $this->declarationsFor($configured)['--color-primary'] ?? null);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function alreadyValidProvider(): array
    {
        return [
            'hex' => ['#1d4ed8'],
            'short hex' => ['#fff'],
            'a keyword' => ['rebeccapurple'],
            'rgb()' => ['rgb(29, 78, 216)'],
            'hsl() with slash alpha' => ['hsl(220 90% 50% / 80%)'],
            'oklch(), which the field comment suggests' => ['oklch(46% 0.2 265)'],
            'color-mix(), as the skins use' => ['color-mix(in oklab, #1d4ed8, white 12%)'],
            'light-dark(), as the tokens use' => ['light-dark(#111827, #f3f4f6)'],
            'var(), pointing at another token' => ['var(--color-secondary)'],
            'light-dark() of two tokens' => ['light-dark(var(--color-fg), var(--color-bg))'],
        ];
    }

    /**
     * The rule that matters: something that is not a colour emits NOTHING, so the skin's token
     * survives and the interface stays visible. Emitting it would take out the derived tokens too.
     *
     * @param string $configured
     */
    #[DataProvider('unusableProvider')]
    public function testAValueThatIsNotAColourIsDroppedRatherThanEmitted(string $configured): void
    {
        $declarations = $this->declarationsFor($configured);

        $this->assertArrayNotHasKey(
            '--color-primary',
            $declarations,
            'An invalid token is worse than no token: everything derived from it dies too.'
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unusableProvider(): array
    {
        return [
            'a sentence' => ['dark blue please'],
            'hex with too many digits' => ['0C640D0C640D'],
            // 3, 4, 6 and 8 are the valid hex lengths, so 5 is the shortest length that is
            // unambiguously not one — 4 is #RGBA and is repaired above, not rejected.
            'hex of a length CSS does not define' => ['0C640'],
            'a number' => ['12345'],
            'a measurement' => ['16px'],
            'a stray hash on its own' => ['#'],
            'a hash with a bad body' => ['#zzz'],
            'an unclosed function' => ['rgb(29, 78, 216'],
            'var() of a name that is not a token' => ['var(--color-brand)'],
            'var() with a fallback' => ['var(--color-secondary, red)'],
        ];
    }

    /**
     * Nothing configured emits nothing, which is the documented "leave blank to use the theme
     * default" behaviour and must not be confused with an invalid value.
     *
     * @param string $configured
     */
    #[DataProvider('blankProvider')]
    public function testAnUnsetColourEmitsNothing(string $configured): void
    {
        $this->assertSame([], $this->declarationsFor($configured));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function blankProvider(): array
    {
        return [
            'empty' => [''],
            'whitespace' => ['   '],
        ];
    }

    /**
     * The readable text colour is derived from the colour, and deriving it was the second casualty:
     * an unparseable primary fell back to white, which is how the button ended up white-on-nothing.
     * With the hash repaired, a dark brand gets white text and a light one gets near-black.
     *
     * @param string $configured
     */
    #[DataProvider('contrastProvider')]
    public function testTheReadableTextColourIsDerivedFromTheRepairedValue(
        string $configured,
        string $expected
    ): void {
        $this->assertSame($expected, $this->declarationsFor($configured)['--color-on-primary'] ?? null);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function contrastProvider(): array
    {
        return [
            'the dark green that broke, now readable' => ['0C640D', '#ffffff'],
            'the same colour written properly' => ['#0C640D', '#ffffff'],
            'a light brand takes dark text' => ['FFE066', '#111111'],
            'white' => ['ffffff', '#111111'],
            'black' => ['000000', '#ffffff'],
            // Not parseable as hex, so it keeps the documented white fallback rather than guessing.
            'a function keeps the white fallback' => ['oklch(46% 0.2 265)', '#ffffff'],
        ];
    }

    /**
     * The secondary fill derives its readable text colour the same way.
     *
     * @param string $configured
     * @param string $expected
     */
    #[DataProvider('contrastProvider')]
    public function testTheSecondaryTextColourIsDerivedTheSameWay(string $configured, string $expected): void
    {
        $this->assertSame($expected, $this->declarationsFor('', $configured)['--color-on-secondary'] ?? null);
    }

    /**
     * The tertiary fill (the highlight button) derives its readable text colour the same way.
     *
     * @param string $configured
     * @param string $expected
     */
    #[DataProvider('contrastProvider')]
    public function testTheTertiaryTextColourIsDerivedTheSameWay(string $configured, string $expected): void
    {
        $this->assertSame($expected, $this->declarationsFor('', '', $configured)['--color-on-tertiary'] ?? null);
    }

    /**
     * The sanitiser is still doing its own job. This is defence in depth rather than the main
     * guard — admin is trusted — but the value lands in an inline style attribute, so a value that
     * could close the declaration must not survive being repaired.
     *
     * @param string $configured
     */
    #[DataProvider('injectionProvider')]
    public function testAValueThatTriesToLeaveTheDeclarationCannotSurvive(string $configured): void
    {
        $emitted = $this->declarationsFor($configured)['--color-primary'] ?? '';

        $this->assertStringNotContainsString(';', $emitted);
        $this->assertStringNotContainsString('"', $emitted);
        $this->assertStringNotContainsString("'", $emitted);
        $this->assertStringNotContainsString(':', $emitted);
        $this->assertStringNotContainsString('<', $emitted);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function injectionProvider(): array
    {
        return [
            'closing the declaration' => ['#fff;color:red'],
            'closing the attribute' => ['#fff" onload="alert(1)'],
            'a url()' => ['url(javascript:alert(1))'],
            'a tag' => ['#fff</style><script>alert(1)</script>'],
        ];
    }

    /**
     * All three brand colours go through the same repair, because all three were stored the same
     * wrong way. Fixing only the one that was reported would leave the other two invalid.
     */
    public function testAllThreeBrandColoursAreRepairedTheSameWay(): void
    {
        $declarations = $this->declarationsFor('0C640D', '527BCB', 'ED9702');

        $this->assertSame('#0C640D', $declarations['--color-primary'] ?? null);
        $this->assertSame('#527BCB', $declarations['--color-secondary'] ?? null);
        $this->assertSame('#ED9702', $declarations['--color-tertiary'] ?? null);
    }

    public function testBackgroundColorAndSurfaceColorAreEmittedWithLightDarkFallback(): void
    {
        $values = [
            'nebula_nft/appearance/background_color' => 'f7f7f0',
            'nebula_nft/appearance/surface_color' => '#ffffff',
        ];

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): mixed => $values[$path] ?? null
        );

        $themeConfig = $this->themeConfig($scopeConfig);

        $declarations = [];
        foreach (explode(';', $themeConfig->cssVarDeclarations()) as $declaration) {
            if ($declaration === '') {
                continue;
            }
            [$name, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            $declarations[$name] = $value;
        }

        $this->assertSame('light-dark(#f7f7f0, #0b0f19)', $declarations['--color-bg'] ?? null);
        $this->assertSame('light-dark(#ffffff, #111827)', $declarations['--color-surface'] ?? null);
    }

    public function testExplicitLightDarkExpressionsArePreservedVerbatim(): void
    {
        $values = [
            'nebula_nft/appearance/background_color' => 'light-dark(#fafafa, #121212)',
        ];

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): mixed => $values[$path] ?? null
        );

        $themeConfig = $this->themeConfig($scopeConfig);

        $declarations = [];
        foreach (explode(';', $themeConfig->cssVarDeclarations()) as $declaration) {
            if ($declaration === '') {
                continue;
            }
            [$name, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            $declarations[$name] = $value;
        }

        $this->assertSame('light-dark(#fafafa, #121212)', $declarations['--color-bg'] ?? null);
    }

    public function testHeaderAndFooterBackgroundClassesDefaultToBody(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn(null);

        $themeConfig = $this->themeConfig($scopeConfig);

        $this->assertSame('bg-bg', $themeConfig->headerBgClass());
        $this->assertSame('bg-bg', $themeConfig->footerBgClass());
    }

    public function testHeaderAndFooterBackgroundClassesResolveSurfaceWhenConfigured(): void
    {
        $values = [
            'nebula_nft/appearance/header_background' => 'surface',
            'nebula_nft/appearance/footer_background' => 'surface',
        ];

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): mixed => $values[$path] ?? null
        );

        $themeConfig = $this->themeConfig($scopeConfig);

        $this->assertSame('bg-surface', $themeConfig->headerBgClass());
        $this->assertSame('bg-surface', $themeConfig->footerBgClass());
    }

    /**
     * The declarations `cssVarDeclarations()` produces, as a name => value map.
     *
     * @return array<string, string>
     */
    private function declarationsFor(string $primary, string $secondary = '', string $tertiary = ''): array
    {
        $values = [
            'nebula_nft/appearance/primary_color' => $primary,
            'nebula_nft/appearance/secondary_color' => $secondary,
            'nebula_nft/appearance/tertiary_color' => $tertiary,
        ];

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(
            static fn (string $path): mixed => $values[$path] ?? null
        );

        $themeConfig = $this->themeConfig($scopeConfig);

        $declarations = [];
        foreach (explode(';', $themeConfig->cssVarDeclarations()) as $declaration) {
            if ($declaration === '') {
                continue;
            }
            [$name, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            $declarations[$name] = $value;
        }

        return $declarations;
    }

    /**
     * ThemeConfig takes more collaborators than this test needs; the ones it does not use are
     * stubbed so the constructor is satisfied without the test pretending to care about them.
     */
    private function themeConfig(ScopeConfigInterface $scopeConfig): ThemeConfig
    {
        $arguments = [];

        foreach ((new \ReflectionClass(ThemeConfig::class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $name = $type instanceof \ReflectionNamedType ? $type->getName() : '';

            if ($name === ScopeConfigInterface::class) {
                $arguments[] = $scopeConfig;
                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
                continue;
            }

            /** @phpstan-ignore-next-line the collaborator list is walked by reflection, so the class is a variable. */
            $arguments[] = $this->createStub($name);
        }

        return new ThemeConfig(...$arguments);
    }
}
