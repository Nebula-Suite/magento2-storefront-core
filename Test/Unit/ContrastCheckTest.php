<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Model\Token\ColorMath;
use Nebula\NftCore\Model\Token\ContrastCheck;
use Nebula\NftCore\Model\Token\TokenList;
use PHPUnit\Framework\TestCase;

class ContrastCheckTest extends TestCase
{
    /**
     * @param array<string, string> $palette
     * @return array<string, float|null> keyed `foreground/background/mode`
     */
    private function ratios(array $palette): array
    {
        $ratios = [];
        foreach ((new ContrastCheck(new TokenList()))->check($palette) as $row) {
            $ratios[$row['foreground'] . '/' . $row['background'] . '/' . $row['mode']] = $row['ratio'];
        }

        return $ratios;
    }

    public function testEveryPairIsMeasuredInBothModes(): void
    {
        $this->assertCount(count(ContrastCheck::PAIRS) * 2, $this->ratios([]));
    }

    public function testLightDarkPicksTheHalfForEachMode(): void
    {
        $ratios = $this->ratios([
            'color-fg' => 'light-dark(#000000, #777777)',
            'color-bg' => 'light-dark(#ffffff, #ffffff)',
        ]);

        $this->assertEqualsWithDelta(21.0, $ratios['color-fg/color-bg/light'], 0.01);
        $this->assertEqualsWithDelta(4.48, $ratios['color-fg/color-bg/dark'], 0.01);
    }

    public function testVarFollowsThePaletteThenItsFallback(): void
    {
        $ratios = $this->ratios([
            'brand' => '#000000',
            'color-primary' => 'var(--brand)',
            'color-on-primary' => 'var(--missing, #ffffff)',
        ]);

        $this->assertEqualsWithDelta(21.0, $ratios['color-on-primary/color-primary/light'], 0.01);
    }

    public function testMissingSurfaceTokensUseTheirDefaults(): void
    {
        $ratios = $this->ratios([]);

        $this->assertNotNull($ratios['color-fg/color-bg/light']);
        $this->assertNotNull($ratios['color-muted/color-surface/dark']);
    }

    public function testUnmeasurableValuesAreNull(): void
    {
        $ratios = $this->ratios([
            'color-primary' => 'oklch(60% 0.2 30)',
            'color-on-primary' => '#ffffff',
            'loop' => 'var(--loop)',
            'color-on-secondary' => 'var(--loop)',
            'color-secondary' => '#000000',
        ]);

        $this->assertNull($ratios['color-on-primary/color-primary/light']);
        $this->assertNull($ratios['color-on-secondary/color-secondary/dark']);
        $this->assertNull($ratios['color-on-tertiary/color-tertiary/light']);
    }

    public function testADarkSingleBackgroundColourBreaksLightModeContrast(): void
    {
        $ratios = $this->ratios([
            'color-fg' => 'light-dark(#111827, #f3f4f6)',
            'color-bg' => ColorMath::wrapLightDark('#1b1418', '#0b0f19'),
        ]);

        $this->assertLessThan(ContrastCheck::MIN_RATIO, $ratios['color-fg/color-bg/light']);
        $this->assertGreaterThanOrEqual(ContrastCheck::MIN_RATIO, $ratios['color-fg/color-bg/dark']);
    }
}
