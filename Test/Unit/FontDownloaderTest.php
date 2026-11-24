<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Fylgja\FontsProvider\Http\Fetcher;
use Fylgja\FontsProvider\Http\Response;
use Magento\Framework\Filesystem\Driver\File;
use Nebula\NftCore\Model\Skin\FontDownloader;
use Nebula\NftCore\Model\Skin\FontsProviderFactory;
use PHPUnit\Framework\TestCase;

/**
 * Downloads against a stubbed Fontsource and a real temp tree, so the written files and CSS are
 * the ones a skin module would get.
 */
class FontDownloaderTest extends TestCase
{
    private string $root;

    /** @var string[] every url the stub was asked for */
    public array $fetched = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nft-fonts-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/view/frontend/web/css', 0777, true);
        $this->fetched = [];
    }

    protected function tearDown(): void
    {
        (new File())->deleteDirectory($this->root);
    }

    public function testItWritesTheFilesAndOneFontFacePerFile(): void
    {
        $result = $this->downloader()->download($this->fonts(), $this->root);

        self::assertSame([
            'view/frontend/web/fonts/manrope-latin-400-normal.woff2',
            'view/frontend/web/fonts/manrope-latin-700-normal.woff2',
        ], $result['files']);
        self::assertSame('wOF2:latin-700-normal', file_get_contents($this->root . '/view/frontend/web/fonts/manrope-latin-700-normal.woff2'));

        $css = $this->css();
        self::assertSame(2, substr_count($css, '@font-face'));
        self::assertStringContainsString('src: url("../fonts/manrope-latin-700-normal.woff2") format("woff2");', $css);
        self::assertStringContainsString('font-weight: 700;', $css);
        self::assertStringContainsString('font-display: swap;', $css);
        self::assertStringContainsString('unicode-range: U+0000-00FF;', $css);
    }

    public function testARerunKeepsFilesAndReplacesOnlyTheManagedBlock(): void
    {
        file_put_contents($this->cssPath(), ".hero { color: red; }\n");

        $this->downloader()->download($this->fonts(), $this->root);
        $second = $this->downloader()->download($this->fonts(), $this->root);

        self::assertSame([], $second['files']);
        self::assertCount(2, $second['skipped']);
        $written = $this->css();
        self::assertSame(1, substr_count($written, FontDownloader::START_MARKER));
        self::assertSame(2, substr_count($written, '@font-face'));
        self::assertStringContainsString('.hero { color: red; }', $written);
    }

    public function testRolesSharingAFamilyFetchEachFileOnce(): void
    {
        $fonts = $this->fonts();
        $fonts['roles']['accent'] = $fonts['roles']['body'];

        $result = $this->downloader()->download($fonts, $this->root);

        self::assertCount(2, $result['files']);
        self::assertSame(2, substr_count($this->css(), '@font-face'));
    }

    public function testAxesAreNotCrossedAcrossRoles(): void
    {
        $fonts = $this->fonts();
        $fonts['roles']['accent'] = $fonts['roles']['body'];
        $fonts['roles']['accent']['download']['weights'] = [700];
        $fonts['roles']['accent']['download']['styles'] = ['italic'];

        $result = $this->downloader()->download($fonts, $this->root);

        $files = $result['files'];
        sort($files);
        self::assertSame([
            'view/frontend/web/fonts/manrope-latin-400-normal.woff2',
            'view/frontend/web/fonts/manrope-latin-700-italic.woff2',
            'view/frontend/web/fonts/manrope-latin-700-normal.woff2',
        ], $files);
        self::assertSame(3, substr_count($this->css(), '@font-face'));
    }

    public function testAFamilyAskingForAFallbackGetsAFaceNamedAsTheTokenStackExpects(): void
    {
        $fonts = $this->fonts();
        $fonts['roles']['body']['fallbacks'] = ['sans-serif'];
        $fonts['roles']['body']['download']['fallback'] = true;

        $result = $this->downloader()->download($fonts, $this->root);

        self::assertSame([], $result['warnings']);
        $css = $this->css();
        self::assertSame(3, substr_count($css, '@font-face'));
        self::assertStringContainsString('font-family: "Manrope fallback";', $css);
        self::assertStringContainsString('src: local("Arial"), local("Liberation Sans"), local("Arimo");', $css);
        self::assertMatchesRegularExpression('/size-adjust: [\d.]+%;/', $css);
    }

    public function testAMissingWeightFailsTheFamilyInsteadOfWritingHalfOfIt(): void
    {
        $fonts = $this->fonts();
        $fonts['roles']['body']['download']['weights'] = [400, 900];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No font file of Manrope could be resolved');

        $this->downloader()->download($fonts, $this->root);
    }

    public function testAFailedDownloadFailsTheRun(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Could not download');

        $this->downloader(failFiles: true)->download($this->fonts(), $this->root);
    }

    public function testAnOrphanStartMarkerLeavesTheCssUntouched(): void
    {
        $original = FontDownloader::START_MARKER . "\n.hand { color: red; }\n";
        file_put_contents($this->cssPath(), $original);

        try {
            $this->downloader()->download($this->fonts(), $this->root);
            self::fail('A start marker without an end marker must be refused.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('module.css', $e->getMessage());
        }

        self::assertSame($original, file_get_contents($this->cssPath()));
    }

    public function testASkinWithoutDownloadsFetchesNothing(): void
    {
        $fonts = $this->fonts();
        unset($fonts['roles']['body']['download']);

        $result = $this->downloader()->download($fonts, $this->root);

        self::assertSame(['files' => [], 'skipped' => [], 'warnings' => []], $result);
        self::assertSame([], $this->fetched);
    }

    /**
     * @return array<string,mixed>
     */
    private function fonts(): array
    {
        return ['roles' => ['body' => [
            'family' => 'Manrope', 'fallbacks' => [], 'preload' => [],
            'download' => ['provider' => 'fontsource', 'weights' => [400, 700], 'styles' => ['normal'], 'subsets' => ['latin'], 'fallback' => false],
        ]], 'stylesheet' => ''];
    }

    private function cssPath(): string
    {
        return $this->root . '/view/frontend/web/css/module.css';
    }

    private function css(): string
    {
        return (string) file_get_contents($this->cssPath());
    }

    /**
     * A downloader on a stub Fontsource: the catalogue entry of Manrope, woff2 files whose body
     * names the variant, and a measurable sfnt for every woff.
     *
     * @param bool $failFiles answer 404 for every font file
     * @return FontDownloader
     */
    private function downloader(bool $failFiles = false): FontDownloader
    {
        $fetcher = new class ($this, $failFiles) implements Fetcher {
            public function __construct(private readonly FontDownloaderTest $test, private readonly bool $failFiles)
            {
            }

            public function fetch(string $url, array $headers = []): Response
            {
                $this->test->fetched[] = $url;
                if (str_starts_with($url, 'https://api.fontsource.org/')) {
                    return new Response(200, (string) json_encode([
                        'id' => 'manrope', 'family' => 'Manrope', 'subsets' => ['latin'], 'styles' => ['normal', 'italic'],
                        'weights' => [400, 700], 'variable' => false, 'unicodeRange' => ['latin' => 'U+0000-00FF'],
                    ]));
                }
                if ($this->failFiles) {
                    return new Response(404, '');
                }
                if (str_ends_with($url, '.woff')) {
                    return new Response(200, FontDownloaderTest::sfnt());
                }

                return new Response(200, 'wOF2:' . basename($url, '.woff2'));
            }
        };

        return new FontDownloader(new FontsProviderFactory($fetcher), new File());
    }

    /**
     * A minimal sfnt: head, hhea, OS/2, a format 4 cmap for space and a to z (glyphs 1 to 27,
     * each 1000 units wide) and their hmtx.
     *
     * @return string
     */
    public static function sfnt(): string
    {
        $head = str_pad('', 18, "\0") . pack('n', 2000) . str_pad('', 34, "\0");
        $hhea = pack('N', 0x00010000) . pack('n3', 1800, 0x10000 - 500, 100) . str_pad('', 24, "\0") . pack('n', 28);
        $os2 = str_pad('', 62, "\0") . pack('n', 0) . str_pad('', 4, "\0")
            . pack('n3', 1600, 0x10000 - 400, 0) . str_pad('', 4, "\0");
        $hmtx = pack('n2', 500, 0) . str_repeat(pack('n2', 1000, 0), 27);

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
