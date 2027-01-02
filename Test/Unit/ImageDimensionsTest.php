<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Every image the storefront renders carries width and height, so the page does not jump while it loads.
 */
final class ImageDimensionsTest extends TestCase
{
    private const SOURCES = __DIR__ . '/../../..';

    public function testEveryImageTagHasWidthAndHeight(): void
    {
        $tags = 0;
        $missing = [];
        foreach ($this->files('/\.(phtml|php)$/') as $file => $source) {
            foreach ($this->tags($source, str_ends_with($file, '.phtml')) as $tag) {
                ++$tags;
                if (!preg_match('/[\s\'":]width=/', $tag) || !preg_match('/[\s\'":]height=/', $tag)) {
                    $missing[] = $file . ': ' . strtok($tag, "\n");
                }
            }
        }

        $this->assertGreaterThan(20, $tags, 'The scan found too few images to mean anything.');
        $this->assertSame([], $missing, 'Give these images width and height.');
    }

    public function testEveryScriptedImageGetsWidthAndHeight(): void
    {
        $missing = [];
        foreach ($this->files('/(?<!\.spec)(?<!\.d)\.ts$/') as $file => $source) {
            preg_match_all('/(\w+) = document\.createElement\(\'img\'\)/', $source, $created);
            foreach ($created[1] as $name) {
                if (!str_contains($source, $name . '.width =') || !str_contains($source, $name . '.height =')) {
                    $missing[] = $file . ': ' . $name;
                }
            }
        }

        $this->assertSame([], $missing, 'Give these images width and height.');
    }

    /**
     * @return iterable<string, string> Path under src/ => contents, tests and admin views left out.
     */
    private function files(string $pattern): iterable
    {
        $root = (string) realpath(self::SOURCES);
        $directories = new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS);
        $filter = new \RecursiveCallbackFilterIterator(
            $directories,
            static fn (\SplFileInfo $entry): bool => !in_array(
                $entry->getFilename(),
                ['node_modules', 'vendor', 'Test', 'tests', 'adminhtml', 'Adminhtml', 'dist', 'dev'],
                true
            )
        );
        foreach (new \RecursiveIteratorIterator($filter) as $entry) {
            if (preg_match($pattern, $entry->getFilename())) {
                yield substr($entry->getPathname(), strlen($root) + 1) => (string) file_get_contents(
                    $entry->getPathname()
                );
            }
        }
    }

    /**
     * Each `<img` with everything up to its end: the closing `>` in a template, the end of the
     * statement in PHP that builds the tag from strings.
     *
     * @return list<string>
     */
    private function tags(string $source, bool $template): array
    {
        $source = (string) preg_replace('~/\*.*?\*/~s', '', $source);
        $source = (string) preg_replace('~<\?php\s*//.*?\?>~s', '', $source);
        $pattern = $template
            ? '~<img\b(?=[\s/]|<\?)(?:<\?.*?\?>|"[^"<]*(?:(?:<\?.*?\?>|<)[^"<]*)*"|[^>])*>~s'
            : '~\'<img\s[^;]*;~s';
        if ($template) {
            // Tags built inside a PHP string end at their statement instead.
            preg_match_all('~\'<img\s[^;]*;~s', $source, $strings);
            $source = (string) preg_replace('~\'<img\s[^;]*;~s', '', $source);
            $source = (string) preg_replace('~^\s*(//|\*).*$~m', '', $source);
        }
        preg_match_all($pattern, $source, $found);

        return array_merge($strings[0] ?? [], $found[0]);
    }
}
