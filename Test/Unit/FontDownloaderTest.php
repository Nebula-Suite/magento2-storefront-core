<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\Filesystem\Driver\File;
use Nebula\NftCore\Model\Skin\FallbackFace;
use Nebula\NftCore\Model\Skin\FontDownloader;
use Nebula\NftCore\Model\Skin\FontsourceClient;
use PHPUnit\Framework\TestCase;

/**
 * Downloads against a stubbed Fontsource and a real temp tree, so the written files and CSS are
 * the ones a skin module would get.
 */
class FontDownloaderTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/nft-fonts-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/view/frontend/web/css', 0777, true);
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
        self::assertSame('bytes:manrope-latin-700-normal', file_get_contents($this->root . '/view/frontend/web/fonts/manrope-latin-700-normal.woff2'));

        $css = (string) file_get_contents($this->root . '/view/frontend/web/css/module.css');
        self::assertSame(2, substr_count($css, '@font-face'));
        self::assertStringContainsString("src: url('../fonts/manrope-latin-700-normal.woff2') format('woff2');", $css);
        self::assertStringContainsString('font-weight: 700;', $css);
        self::assertStringContainsString('unicode-range: U+0000-00FF;', $css);
    }

    public function testARerunKeepsFilesAndReplacesOnlyTheManagedBlock(): void
    {
        $css = $this->root . '/view/frontend/web/css/module.css';
        file_put_contents($css, ".hero { color: red; }\n");

        $this->downloader()->download($this->fonts(), $this->root);
        $second = $this->downloader()->download($this->fonts(), $this->root);

        self::assertSame([], $second['files']);
        self::assertCount(2, $second['skipped']);
        $written = (string) file_get_contents($css);
        self::assertSame(1, substr_count($written, FontDownloader::START_MARKER));
        self::assertSame(2, substr_count($written, '@font-face'));
        self::assertStringContainsString('.hero { color: red; }', $written);
    }

    public function testHeadingAndAccentSharingAFamilyFetchItOnce(): void
    {
        $fonts = $this->fonts();
        $fonts['roles']['accent'] = $fonts['roles']['body'];

        $result = $this->downloader()->download($fonts, $this->root);

        self::assertCount(2, $result['files']);
    }

    public function testAMissingVariantIsAWarningNotAFile(): void
    {
        $fonts = $this->fonts();
        $fonts['roles']['body']['download']['weights'] = [400, 900];

        $result = $this->downloader()->download($fonts, $this->root);

        self::assertCount(1, $result['files']);
        self::assertSame(['Manrope has no latin 900 normal in woff2.'], $result['warnings']);
    }

    public function testAFamilyAskingForAFallbackGetsItsFaceMeasuredFromTheRegularTtf(): void
    {
        $fonts = $this->fonts();
        $fonts['roles']['body']['fallbacks'] = ['sans-serif'];
        $fonts['roles']['body']['download']['fallback'] = true;
        $face = $this->createMock(FallbackFace::class);
        $face->expects(self::once())->method('rule')
            ->with('Manrope', ['sans-serif'], 'bytes:manrope-latin-400-normal.ttf')
            ->willReturn("@font-face {\n    font-family: 'Manrope fallback';\n}");

        $result = $this->downloader($face)->download($fonts, $this->root);

        self::assertSame([], $result['warnings']);
        $css = (string) file_get_contents($this->root . '/view/frontend/web/css/module.css');
        self::assertSame(3, substr_count($css, '@font-face'));
        self::assertStringContainsString("font-family: 'Manrope fallback';", $css);
    }

    public function testAnUnreadableTtfIsAWarningNotAFace(): void
    {
        $fonts = $this->fonts();
        $fonts['roles']['body']['fallbacks'] = ['sans-serif'];
        $fonts['roles']['body']['download']['fallback'] = true;

        $result = $this->downloader()->download($fonts, $this->root);

        self::assertSame(['Manrope has no readable TrueType file, so no fallback face was written.'], $result['warnings']);
        self::assertSame(2, substr_count((string) file_get_contents($this->root . '/view/frontend/web/css/module.css'), '@font-face'));
    }

    public function testAxesAreNotCrossedAcrossRoles(): void
    {
        $fonts = $this->fonts();
        $fonts['roles']['accent'] = $fonts['roles']['body'];
        $fonts['roles']['accent']['download']['weights'] = [700];
        $fonts['roles']['accent']['download']['styles'] = ['italic'];

        $result = $this->downloader()->download($fonts, $this->root);

        self::assertSame([
            'view/frontend/web/fonts/manrope-latin-400-normal.woff2',
            'view/frontend/web/fonts/manrope-latin-700-italic.woff2',
            'view/frontend/web/fonts/manrope-latin-700-normal.woff2',
        ], $result['files']);
    }

    public function testAnOrphanStartMarkerLeavesTheCssUntouched(): void
    {
        $css = $this->root . '/view/frontend/web/css/module.css';
        $original = FontDownloader::START_MARKER . "\n.hand { color: red; }\n";
        file_put_contents($css, $original);

        try {
            $this->downloader()->download($this->fonts(), $this->root);
            self::fail('A start marker without an end marker must be refused.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('module.css', $e->getMessage());
        }

        self::assertSame($original, file_get_contents($css));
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

    private function downloader(?FallbackFace $face = null): FontDownloader
    {
        $variants = [];
        foreach ([400, 700] as $weight) {
            foreach (['normal', 'italic'] as $style) {
                foreach (['woff2', 'ttf'] as $format) {
                    $variants[(string) $weight][$style]['latin']['url'][$format] = "https://cdn.jsdelivr.net/fontsource/fonts/manrope@latest/latin-$weight-$style.$format";
                }
            }
        }

        $client = $this->createStub(FontsourceClient::class);
        $client->method('metadata')->willReturn(['variants' => $variants, 'unicodeRange' => ['latin' => 'U+0000-00FF']]);
        $client->method('file')->willReturnCallback(
            static fn (string $url): string => 'bytes:manrope-' . basename($url, '.woff2')
        );

        return new FontDownloader($client, new File(), $face ?? new FallbackFace());
    }
}
