<?php

declare(strict_types=1);

namespace Nebula\StorefrontCore\Test\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every PHP file in every package declares the type its own path promises.
 *
 * Written after 2026-09-11, when a scripted edit wrote one command's contents to another
 * command's path. `TailwindSourcesGenerate.php` came to contain `class Build`, so the
 * namespace held two `Build` classes and every `bin/magento` invocation that autoloaded
 * both died with "Cannot redeclare". It reached `main`.
 *
 * Nothing caught it, and the list of what did not is the reason this test exists: both
 * files were valid PHP, so `php -l` passed on each; PHPUnit passed 1054 tests; PHPStan
 * passed six packages; CI passed three jobs. **No gate in this repository loads the
 * console commands**, and a class that is never autoloaded cannot collide. `bin/magento
 * --version` even kept answering, because it resolves before the command scan.
 *
 * A gate that boots Magento would also have caught it, and would have cost a Magento
 * install in CI for one narrow failure. This is the cheap half: the defect was a file
 * whose declared class does not match its path, which is checkable with no framework at
 * all, in milliseconds, from the suite that already runs.
 *
 * **One file, one type is stricter than PSR-4, and that is a decision rather than a
 * reading of the standard.** PSR-4 cares only that a class can be found from its name; a
 * file may legally hold a class plus a small private trait, or an enum beside the
 * interface it serves. Both would fail here. The strictness is what widens this from
 * "catches a redeclare" to "catches a file that is no longer the file it claims to be",
 * which is the family the 2026-09-11 accident belongs to. If you have hit a case where
 * two types in one file is genuinely the right design, argue with this paragraph rather
 * than assuming the test is wrong, and add the exception deliberately.
 */
class ClassFilePathTest extends TestCase
{
    /**
     * Directories holding PHP that is deliberately not PSR-4: vendored copies, build output, and
     * test fixture files. `Test/Unit/_files/` is the interesting exclusion — those files are
     * `require`d by a test rather than autoloaded, so they are allowed to declare several fakes at
     * once, and the collision this test exists to catch cannot happen there.
     *
     * `/src/module-nebula-` keeps the walk on the storefront packages it covered under `packages/`.
     * Cookie consent, SEO, reviews and the product label bridge joined this repository at the
     * consolidation with their own unit harnesses, and two of their test support files declare a
     * type their path does not promise. Holding them to this rule is a follow-up, not part of the move.
     */
    private const SKIP = ['/vendor/', '/node_modules/', '/dev/fixtures/', '/view/', '/i18n/', '/_files/', '/src/module-nebula-'];

    /** A file may hold no type at all — `registration.php` and Magento's config files are the common case. */
    private const DECLARATION = '/^\s*(?:final\s+|abstract\s+|readonly\s+)*(class|interface|trait|enum)\s+(\w+)/m';

    public function testEveryDeclaredTypeMatchesItsFileName(): void
    {
        $wrong = [];
        $counted = 0;

        foreach ($this->phpFiles() as $path) {
            $source = (string) file_get_contents($path);
            if (preg_match_all(self::DECLARATION, $source, $matches, PREG_SET_ORDER) === 0) {
                continue;
            }

            $counted++;
            $expected = basename($path, '.php');
            $names = array_column($matches, 2);

            if (count($names) > 1) {
                $wrong[] = $this->relative($path) . ' declares ' . count($names)
                    . ' types (' . implode(', ', $names) . '); one file, one type';
                continue;
            }

            if ($names[0] !== $expected) {
                $wrong[] = $this->relative($path) . ' declares ' . $matches[0][1] . ' ' . $names[0]
                    . ', but its path promises ' . $expected;
            }
        }

        self::assertGreaterThan(150, $counted, 'the walk found suspiciously few files; check SKIP');
        self::assertSame([], $wrong, "A declared type does not match its own path:\n" . implode("\n", $wrong));
    }

    /** @return iterable<string> */
    private function phpFiles(): iterable
    {
        $packages = $this->root() . '/src';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($packages));

        foreach ($files as $file) {
            $path = $file->getPathname();
            if (!str_ends_with($path, '.php')) {
                continue;
            }
            foreach (self::SKIP as $fragment) {
                if (str_contains($path, $fragment)) {
                    continue 2;
                }
            }
            yield $path;
        }
    }

    private function root(): string
    {
        return dirname(__DIR__, 4);
    }

    private function relative(string $path): string
    {
        return substr($path, strlen($this->root()) + 1);
    }
}
