<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Model\Skin\FallbackFace;
use PHPUnit\Framework\TestCase;

/**
 * Reads a TrueType file built in the test, so every metric the fallback face is computed from is
 * known exactly.
 */
class FallbackFaceTest extends TestCase
{
    public function testItReadsHheaMetricsAndTheWeightedWidth(): void
    {
        $metrics = (new FallbackFace())->metrics(self::ttf());

        self::assertSame(
            ['unitsPerEm' => 2000, 'ascent' => 1800, 'descent' => -500, 'lineGap' => 100, 'width' => 1000],
            $metrics
        );
    }

    public function testTypoMetricsWinWhenTheFontAsksForThem(): void
    {
        $metrics = (new FallbackFace())->metrics(self::ttf(useTypo: true));

        self::assertSame([1600, -400, 0], [$metrics['ascent'], $metrics['descent'], $metrics['lineGap']]);
    }

    public function testTheRuleReshapesTheFirstKnownFallback(): void
    {
        $rule = (new FallbackFace())->rule('Manrope', ['Inter', 'ui-sans-serif', 'Georgia'], self::ttf());

        // Georgia is named, so it wins over the generic: size-adjust (1000/2000) / (903/2048).
        self::assertSame(<<<CSS
            @font-face {
                font-family: 'Manrope fallback';
                src: local('Georgia'), local('Gelasio');
                size-adjust: 113.4%;
                ascent-override: 79.37%;
                descent-override: 22.05%;
                line-gap-override: 4.41%;
            }
            CSS, $rule);
    }

    public function testAGenericFallbackStandsInForItsSystemFont(): void
    {
        self::assertSame('Arial', FallbackFace::systemFont(['system-ui'])['local'][0] ?? null);
        self::assertSame('Times New Roman', FallbackFace::systemFont(['serif'])['local'][0] ?? null);
        self::assertNull(FallbackFace::systemFont(['cursive']));
    }

    public function testNoRuleWithoutAKnownFallbackOrAReadableFile(): void
    {
        $face = new FallbackFace();

        self::assertNull($face->rule('Manrope', ['cursive'], self::ttf()));
        self::assertNull($face->rule('Manrope', ['sans-serif'], "wOF2\x00\x01"));
        self::assertNull($face->metrics(''));
    }

    /**
     * A minimal sfnt: head, hhea, OS/2, a format 4 cmap for space and a to z (glyphs 1 to 27,
     * each 1000 units wide) and their hmtx.
     */
    private static function ttf(bool $useTypo = false): string
    {
        $head = str_pad('', 18, "\0") . pack('n', 2000) . str_pad('', 34, "\0");
        $hhea = pack('N', 0x00010000) . pack('n3', 1800, 0x10000 - 500, 100) . str_pad('', 24, "\0") . pack('n', 28);
        $os2 = str_pad('', 62, "\0") . pack('n', $useTypo ? 1 << 7 : 0) . str_pad('', 4, "\0")
            . pack('n3', 1600, 0x10000 - 400, 0) . str_pad('', 4, "\0");
        $hmtx = pack('n2', 500, 0) . str_repeat(pack('n2', 1000, 0), 27);

        // Segments: 32 to glyph 1, 97..122 to glyphs 2..27, and the closing 0xFFFF.
        $ends = [32, 122, 0xFFFF];
        $starts = [32, 97, 0xFFFF];
        $deltas = [(1 - 32) & 0xFFFF, (2 - 97) & 0xFFFF, 1];
        $format4 = pack('n7', 4, 16 + 8 * 3, 0, 6, 4, 1, 2)
            . pack('n*', ...$ends) . pack('n', 0) . pack('n*', ...$starts) . pack('n*', ...$deltas) . pack('n3', 0, 0, 0);
        $cmap = pack('n2', 0, 1) . pack('n2N', 3, 1, 12) . $format4;

        $tables = ['OS/2' => $os2, 'cmap' => $cmap, 'head' => $head, 'hhea' => $hhea, 'hmtx' => $hmtx];
        $offset = 12 + 16 * count($tables);
        $directory = pack('Nn4', 0x00010000, count($tables), 0, 0, 0);
        $body = '';
        foreach ($tables as $tag => $bytes) {
            $directory .= $tag . pack('N3', 0, $offset + strlen($body), strlen($bytes));
            $body .= $bytes;
        }

        return $directory . $body;
    }
}
