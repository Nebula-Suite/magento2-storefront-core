<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Model\Token\ColorMath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ColorMathTest extends TestCase
{
    /**
     * @param string $value
     */
    #[DataProvider('rejectedProvider')]
    public function testAValueThatIsNotACssColourIsRejected(string $value): void
    {
        $this->assertSame('', ColorMath::usable($value));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function rejectedProvider(): array
    {
        return [
            'a bare word' => ['banana'],
            'a word that looks like a property' => ['inherit'],
            'a hyphenated word' => ['dark-blue'],
            'a word with a typo in a colour name' => ['rebeccapurpel'],
            'an unknown function' => ['calc(1px + 2px)'],
            'a url function' => ['url(https://example.com/x.png)'],
            'a function that merely starts like a colour' => ['rgbx(1, 2, 3)'],
            'var() to a property that may not exist' => ['var(--nope)'],
            'light-dark() with words for halves' => ['light-dark(foo, bar)'],
            'light-dark() with one invalid half' => ['light-dark(#111, nope)'],
            'light-dark() with a var() half' => ['light-dark(var(--nope), #eee)'],
            'light-dark() with one half' => ['light-dark(#111)'],
        ];
    }

    /**
     * @param string $value
     */
    #[DataProvider('acceptedProvider')]
    public function testValidCssColoursAreKept(string $value): void
    {
        $this->assertSame($value, ColorMath::usable($value));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function acceptedProvider(): array
    {
        return [
            'named colour' => ['rebeccapurple'],
            'named colour in upper case' => ['Red'],
            'transparent' => ['transparent'],
            'currentColor' => ['currentColor'],
            'hex' => ['#1d4ed8'],
            'rgb()' => ['rgb(29 78 216)'],
            'hsl()' => ['hsl(220 90% 50%)'],
            'oklch()' => ['oklch(46% 0.2 265)'],
            'light-dark()' => ['light-dark(#111, #eee)'],
            'color-mix()' => ['color-mix(in oklab, red, white 12%)'],
        ];
    }

    public function testAVarIsKeptOnlyWhenItNamesAKnownToken(): void
    {
        $known = ['color-primary', 'color-bg'];

        $this->assertSame('var(--color-bg)', ColorMath::usable('var(--color-bg)', $known));
        $this->assertSame('', ColorMath::usable('var(--color-nope)', $known));
        $this->assertSame('', ColorMath::usable('var(--color-bg)'));
        $this->assertSame(
            'light-dark(#fff, var(--color-primary))',
            ColorMath::usable('light-dark(#fff, var(--color-primary))', $known)
        );
    }

    public function testABareHexIsRepaired(): void
    {
        $this->assertSame('#0C640D', ColorMath::usable('0C640D'));
    }

    public function testContrastRatioOfBlackOnWhiteIsTwentyOne(): void
    {
        $this->assertEqualsWithDelta(21.0, ColorMath::contrastRatio('#000', '#ffffff'), 0.001);
    }

    public function testContrastRatioIsSymmetric(): void
    {
        $this->assertSame(ColorMath::contrastRatio('#777777', '#fff'), ColorMath::contrastRatio('#fff', '#777777'));
    }

    public function testGreySevensOnWhiteFallJustBelowAa(): void
    {
        $ratio = ColorMath::contrastRatio('#777777', '#ffffff');
        $this->assertEqualsWithDelta(4.48, $ratio, 0.01);
        $this->assertLessThan(4.5, $ratio);
    }

    public function testContrastRatioIsNullForAColourItCannotCompute(): void
    {
        $this->assertNull(ColorMath::contrastRatio('oklch(0.5 0.1 200)', '#ffffff'));
        $this->assertNull(ColorMath::contrastRatio('#111111', 'var(--color-bg)'));
    }

    /**
     * @param string $color
     * @param string $expected
     */
    #[DataProvider('contrastProvider')]
    public function testTheOnColourIsTheTextColourWithTheHigherRatio(string $color, string $expected): void
    {
        $this->assertSame($expected, ColorMath::contrast($color));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function contrastProvider(): array
    {
        return [
            // Luminance 0.25: below the old 0.5 cut-off, so it got white at 3.32:1; dark is 5.70:1.
            'a mid tone blue' => ['#7c8db5', '#111111'],
            'white' => ['#ffffff', '#111111'],
            'black' => ['#000000', '#ffffff'],
            'a dark brand blue' => ['#1d4ed8', '#ffffff'],
            'short hex' => ['#fc0', '#111111'],
            'a light-dark() pair' => ['light-dark(#7c8db5, #1e293b)', 'light-dark(#111111, #ffffff)'],
            'a colour it cannot parse' => ['oklch(46% 0.2 265)', '#ffffff'],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function singleColourProvider(): array
    {
        return [
            'pale' => ['#f2f6f5', 'light-dark(#f2f6f5, #0b0f19)'],
            'mid' => ['#808080', 'light-dark(#808080, #0b0f19)'],
            'dark' => ['#656148', 'light-dark(#656148, #0b0f19)'],
            'black' => ['#000000', 'light-dark(#000000, #0b0f19)'],
            'not a hex colour' => ['oklch(30% 0.1 250)', 'light-dark(oklch(30% 0.1 250), #0b0f19)'],
        ];
    }

    #[DataProvider('singleColourProvider')]
    public function testASingleColourIsAlwaysTheLightModeValue(string $color, string $expected): void
    {
        $this->assertSame($expected, ColorMath::wrapLightDark($color, '#0b0f19'));
    }

    public function testALightDarkValueIsLeftUntouched(): void
    {
        $this->assertSame(
            'light-dark(#111111, #eeeeee)',
            ColorMath::wrapLightDark('light-dark(#111111, #eeeeee)', '#0b0f19')
        );
    }
}
