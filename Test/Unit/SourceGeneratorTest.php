<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\Tailwind\SourceGenerator;
use Nebula\NftCore\Model\Tailwind\TemplateClassScanner;

/**
 * The generator that writes what the Tailwind build reads.
 *
 * It runs against a REAL directory tree in a temp dir, with the real file driver, because the class
 * is built on `realpath()`: a module whose path cannot be resolved is silently dropped from
 * discovery, and every emitted `@source`/`@import` line is a path computed *between* two resolved
 * directories. A stubbed filesystem would let the relative-path arithmetic — the part that decides
 * whether Vite finds anything at all — be asserted against numbers the test made up. The same
 * reasoning the image-upload validator was written under.
 *
 * Two artefacts come out of one run, and they fail differently. `nebula-source.css` is the
 * `@source` list for module components; get a path wrong and those components' classes are purged
 * from the bundle with nothing to say so. `tailwind-scanned.txt` is the harvested template
 * safelist, which has to land INSIDE `web/` or the served build never looks at it.
 *
 * `--scanned-only` exists because `nebula-source.css` drifts: a dev checkout does not have every
 * module installed, so regenerating it locally would commit a shorter `@source` list than
 * production needs. So the mode is not an optimisation — it is what keeps a developer from quietly
 * deleting other people's modules from the build.
 *
 * Module stylesheets used to be a third artefact here, an `@import` manifest the skins bundled.
 * They are not any more: a Vite input cannot reach a store with no Node, so they ship as their own
 * `<link>`. {@see \Nebula\NftCore\Test\Unit\ModuleAssetRegistryTest}.
 */
class SourceGeneratorTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        $this->root = (string) realpath((string) sys_get_temp_dir())
            . '/nft-source-generator-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/app/etc', 0o777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->root);
    }

    // ── discovery ──────────────────────────────────────────────────────────────────────────────

    /**
     * A module is discovered by directory convention rather than by name or dependency, which is
     * what lets a third-party extension contribute classes without this package knowing about it.
     */
    #[DataProvider('componentDirProvider')]
    public function testAModuleShippingComponentsIsDiscoveredByConvention(string $dir): void
    {
        $this->makeModule('Vendor_Widget', [$dir => []]);

        $result = $this->generate();

        $this->assertSame(1, $result['modules']);
        $this->assertStringContainsString('Vendor_Widget', $this->read('nebula-source.css'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function componentDirProvider(): array
    {
        return [
            'frontend component templates' => ['view/frontend/templates/component'],
            'adminhtml component definitions' => ['view/adminhtml/component'],
        ];
    }

    /**
     * Discovery accepts a module on EITHER component directory, so the emitted `@source` lines have
     * to be decided per directory rather than per module. They were not: both were emitted for
     * every discovered module, and a module discovered by its admin components alone therefore got
     * a glob pointing at a `view/frontend/templates` it does not have.
     *
     * That is a path resolving to nothing **on the machine that just wrote it**, and it is the
     * reason a generated file could not simply be held to the same rule as a hand-authored one
     * (#62). Tailwind says nothing about a glob that matches nothing, so it took a gate to see it.
     *
     * @param string[] $present
     * @param string[] $absent
     */
    #[DataProvider('halfEquippedModuleProvider')]
    public function testOnlyDirectoriesThatExistAreEmitted(string $dir, array $present, array $absent): void
    {
        $this->makeModule('Vendor_Half', [$dir => []]);

        $this->generate();
        $css = $this->read('nebula-source.css');

        foreach ($present as $glob) {
            $this->assertStringContainsString($glob, $css);
        }
        foreach ($absent as $glob) {
            $this->assertStringNotContainsString($glob, $css);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string[], 2: string[]}>
     */
    public static function halfEquippedModuleProvider(): array
    {
        return [
            'admin components only' => [
                'view/adminhtml/component',
                ['view/adminhtml/component/*.json'],
                ['view/frontend/templates/**/*.phtml'],
            ],
            'frontend component templates only' => [
                'view/frontend/templates/component',
                ['view/frontend/templates/**/*.phtml'],
                ['view/adminhtml/component/*.json'],
            ],
        ];
    }

    /** And a module that ships neither is not in the list, however much else it ships. */
    public function testAModuleWithNoComponentsIsNotDiscovered(): void
    {
        $this->makeModule('Vendor_Plain', ['view/frontend/templates' => [], 'etc' => []]);

        $this->assertSame(0, $this->generate()['modules']);
    }

    /**
     * The event is the opt-in for a module that emits Tailwind classes outside a CMS component —
     * the only route in for something the convention cannot see.
     */
    public function testAModuleCanOptInThroughTheEvent(): void
    {
        $this->makeModule('Vendor_OptIn', ['src' => []]);

        $result = $this->generate(sources: [$this->root . '/app/code/Vendor_OptIn/src']);

        $this->assertSame(1, $result['modules']);
    }

    /** A relative source is resolved against the Magento root, which is how an observer writes one. */
    public function testARelativeOptInSourceIsResolvedAgainstTheRoot(): void
    {
        $this->makeModule('Vendor_OptIn', ['src' => []]);

        $result = $this->generate(sources: ['app/code/Vendor_OptIn/src']);

        $this->assertSame(1, $result['modules']);
    }

    /**
     * A source that does not resolve is dropped rather than written as a broken `@source`. An
     * observer in a module that was later removed would otherwise emit a path Vite cannot glob.
     *
     * @param string $source
     */
    #[DataProvider('badSourceProvider')]
    public function testAnUnresolvableOptInSourceIsDropped(string $source): void
    {
        $this->assertSame(0, $this->generate(sources: [$source])['modules']);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function badSourceProvider(): array
    {
        return [
            'an empty string' => [''],
            'a directory that is not there' => ['app/code/Vendor_Gone/src'],
            'an absolute path that is not there' => ['/nowhere/at/all'],
        ];
    }

    /** The same directory reached twice — by convention and by opt-in — is listed once. */
    public function testAModuleDiscoveredTwiceIsListedOnce(): void
    {
        $this->makeModule('Vendor_Widget', ['view/adminhtml/component' => []]);

        $result = $this->generate(sources: [$this->root . '/app/code/Vendor_Widget']);

        $this->assertSame(1, $result['modules']);
    }

    /** Sorted, because the output is committed and an unstable order is a diff on every build. */
    public function testTheDiscoveredModulesAreSorted(): void
    {
        foreach (['Vendor_Zeta', 'Vendor_Alpha', 'Vendor_Mid'] as $module) {
            $this->makeModule($module, ['view/adminhtml/component' => []]);
        }

        $this->generate();

        $css = $this->read('nebula-source.css');
        $positions = array_map(
            static fn (string $m): int => (int) strpos($css, $m),
            ['Vendor_Alpha', 'Vendor_Mid', 'Vendor_Zeta']
        );

        $this->assertSame($positions, array_values(array_filter($positions)), 'Sorted, and all present.');
        $this->assertGreaterThan($positions[0], $positions[1]);
        $this->assertGreaterThan($positions[1], $positions[2]);
    }

    // ── what is written ────────────────────────────────────────────────────────────────────────

    /**
     * Both globs for a module that has both: templates carry structural classes, component JSON
     * carries tokens. In a fixed order, so the generated file is stable across runs.
     *
     * This test used to equip the module with `view/adminhtml/component` alone and expect both
     * globs anyway, which is the defect in #62 written down as an expectation.
     */
    public function testEachModuleGetsBothOfItsSourceGlobs(): void
    {
        $this->makeModule('Vendor_Widget', [
            'view/frontend/templates/component' => [],
            'view/adminhtml/component' => [],
        ]);
        $this->generate();

        $css = $this->read('nebula-source.css');

        $this->assertStringContainsString('/view/frontend/templates/**/*.phtml";', $css);
        $this->assertStringContainsString('/view/adminhtml/component/*.json";', $css);
        $this->assertLessThan(
            strpos($css, 'view/adminhtml/component/*.json'),
            strpos($css, 'view/frontend/templates/**/*.phtml')
        );
    }

    /**
     * The paths are relative to the generated directory, not absolute — the file is committed and
     * read on machines whose Magento root is somewhere else entirely.
     */
    public function testTheEmittedPathsAreRelativeToTheGeneratedFile(): void
    {
        $this->makeModule('Vendor_Widget', ['view/adminhtml/component' => []]);
        $this->generate();

        $css = $this->read('nebula-source.css');

        $this->assertStringNotContainsString($this->root, $css, 'No absolute path may be committed.');
        // `app/` is the common prefix between the generated dir and the module, so it is climbed
        // past rather than repeated — the relative path starts at what the two do not share.
        $this->assertMatchesRegularExpression('#@source "(\.\./)+code/Vendor_Widget/#', $css);
    }

    /** Every generated file says so, because the alternative is someone editing one by hand. */
    #[DataProvider('generatedFileProvider')]
    public function testEveryGeneratedFileSaysItIsGenerated(string $file): void
    {
        $this->makeModule('Vendor_Widget', ['view/adminhtml/component' => []]);
        $this->generate();

        $this->assertStringContainsString('do not edit by hand', strtolower($this->read($file)));
        $this->assertStringContainsString('nebula:nft-tailwind:sources', $this->read($file));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function generatedFileProvider(): array
    {
        return [
            'the source list' => ['nebula-source.css'],
            'the scanned safelist' => ['tailwind-scanned.txt'],
        ];
    }

    /**
     * The safelist lands inside `web/`, which is the entire reason it exists — the served build
     * scans the Vite root and nothing else.
     */
    public function testTheScannedSafelistLandsInsideTheViteRoot(): void
    {
        $this->generate();

        $this->assertFileExists($this->themeDir() . '/web/css/generated/tailwind-scanned.txt');
    }

    // ── Installed, not enabled ───────────────────────────────────────────────────────────────

    public function testDiscoveryAsksWhatIsOnDiskAndNotWhatIsEnabled(): void
    {
        // The policy, asserted rather than described. Scoping to enabled modules would make the
        // compiled CSS depend on the module list, so disabling and re-enabling a module would leave
        // its components unstyled until somebody regenerated and rebuilt — silently, because
        // nothing errors and the markup still looks right. Dead CSS for an unused module is the
        // cheaper failure.
        //
        // Reflection because there is nothing else to point at: the rule IS the absence of a
        // dependency, and a future refactor that quietly adds one should have to change this line.
        $dependencies = array_map(
            static fn (\ReflectionParameter $parameter): string => (string) $parameter->getType(),
            (new \ReflectionClass(SourceGenerator::class))->getConstructor()?->getParameters() ?? []
        );

        $this->assertContains(ComponentRegistrar::class, $dependencies);
        foreach ($dependencies as $dependency) {
            $this->assertStringNotContainsString(
                'ModuleList',
                $dependency,
                'discovery is by what is installed; asking what is enabled changes the policy'
            );
        }
    }

    // ── The staleness fingerprint, and the policy behind what it covers ──────────────────────

    public function testTheSafelistRecordsADigestOfTheFilesItWasBuiltFrom(): void
    {
        // Regenerating needs a booted Magento; the build that consumes this file runs in CI with
        // Node and nothing else. A digest of the inputs is what lets that build tell a fresh
        // safelist from a stale one without re-running the generator — and without a second
        // implementation of the class grammar, which is the trap T-19 already records.
        $this->generate();

        $this->assertMatchesRegularExpression(
            '/^# inputs-sha256: [0-9a-f]{64}$/m',
            $this->read('tailwind-scanned.txt')
        );
    }

    public function testTheDigestChangesWhenATemplateChanges(): void
    {
        $this->generate();
        $before = $this->read('tailwind-scanned.txt');

        file_put_contents($this->themeDir() . '/Magento_Theme/templates/extra.phtml', '<div class="gap-4"></div>');
        $this->generate();

        $this->assertNotSame($this->digestOf($before), $this->digestOf($this->read('tailwind-scanned.txt')));
    }

    public function testTheDigestIsUnchangedWhenNothingIs(): void
    {
        // Otherwise the gate cries wolf on every build and gets switched off.
        $this->generate();
        $first = $this->digestOf($this->read('tailwind-scanned.txt'));
        $this->generate();

        $this->assertSame($first, $this->digestOf($this->read('tailwind-scanned.txt')));
    }

    public function testTheScopeSaysWhenInputsOutsideTheThemeContributed(): void
    {
        // The digest covers the theme's own templates only: a companion module's path depends on
        // the install layout, and it is absent from a bare checkout. Recording the scope lets a
        // checker decline rather than fail on inputs it cannot see.
        $this->makeModule('Vendor_Widget', ['view/frontend/templates' => ['a.phtml' => '<b class="gap-4"></b>']]);
        $this->generate(extraModules: ['Vendor_Widget']);

        $this->assertStringContainsString('# inputs-scope: theme+extra-modules', $this->read('tailwind-scanned.txt'));
    }

    public function testTheScopeIsThemeOnlyByDefault(): void
    {
        $this->generate();

        $this->assertStringContainsString('# inputs-scope: theme-only', $this->read('tailwind-scanned.txt'));
    }

    /**
     * The files the real scanner would read under these roots.
     *
     * @param string[] $roots
     * @return list<string>
     */
    private static function templateFilesUnder(array $roots): array
    {
        $files = [];
        foreach ($roots as $root) {
            if (!is_dir($root)) {
                continue;
            }
            $walk = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($walk as $entry) {
                $path = (string) $entry;
                if (str_ends_with($path, '.phtml') || str_ends_with($path, '.json')) {
                    $files[] = $path;
                }
            }
        }
        sort($files, SORT_STRING);

        return $files;
    }

    /** The recorded digest, so a case can compare two generations without quoting a hash. */
    private function digestOf(string $safelist): string
    {
        preg_match('/^# inputs-sha256: ([0-9a-f]{64})$/m', $safelist, $match);

        return $match[1] ?? '';
    }

    public function testTheScannedSafelistCarriesTheHarvestedClasses(): void
    {
        $result = $this->generate(classes: ['gap-4', 'rounded-lg']);

        $this->assertSame(['frontend/Nebula/Nft' => 2], $result['scanned']);
        $this->assertStringContainsString("gap-4\nrounded-lg\n", $this->read('tailwind-scanned.txt'));
    }

    /** The manifest is a record of what was discovered, with root-relative paths a human can read. */
    public function testTheManifestRecordsWhatWasDiscovered(): void
    {
        $this->makeModule('Vendor_Widget', ['view/adminhtml/component' => []]);

        $result = $this->generate();

        $manifest = json_decode((string) file_get_contents($result['manifest']), true);
        $this->assertSame(['sources' => [['src' => 'app/code/Vendor_Widget']]], $manifest);
    }

    // ── which templates are scanned ────────────────────────────────────────────────────────────

    /** The theme's own `<Vendor_Module>/templates` directories, and not its `web/` or `etc/`. */
    public function testTheThemesOwnTemplateDirectoriesAreScanned(): void
    {
        mkdir($this->themeDir() . '/Magento_Catalog/templates', 0o777, true);
        mkdir($this->themeDir() . '/etc', 0o777, true);

        $this->generate();

        $this->assertSame(
            [
                $this->themeDir() . '/Magento_Catalog/templates',
                $this->themeDir() . '/Magento_Theme/templates',
            ],
            $this->scannedRoots
        );
    }

    /**
     * A companion module's templates are scanned too, resolved through the registrar so the path
     * works in a dev symlink and in a vendor install alike.
     */
    public function testAConfiguredCompanionModulesTemplatesAreScanned(): void
    {
        $this->makeModule('Vendor_Companion', ['view/frontend/templates' => []]);

        $this->generate(extraModules: ['Vendor_Companion']);

        $this->assertContains($this->root . '/app/code/Vendor_Companion/view/frontend/templates', $this->scannedRoots);
    }

    /**
     * A companion module that cannot contribute templates is skipped rather than scanned as a path
     * that is not there. Both ways it can fail: not registered at all, and registered but shipping
     * no `view/frontend/templates` — the second is an ordinary module that simply has none.
     */
    #[DataProvider('absentCompanionProvider')]
    public function testACompanionModuleWithNoTemplatesIsSkipped(string $code, bool $installed): void
    {
        if ($installed) {
            $this->makeModule($code, ['etc' => []]);
        }

        $this->generate(extraModules: [$code]);

        $this->assertSame([$this->themeDir() . '/Magento_Theme/templates'], $this->scannedRoots);
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function absentCompanionProvider(): array
    {
        return [
            'not installed at all' => ['Vendor_Absent', false],
            'installed but shipping no templates' => ['Vendor_NoTemplates', true],
        ];
    }

    // ── themes ─────────────────────────────────────────────────────────────────────────────────

    /** A theme that is not installed is reported as skipped rather than written to. */
    public function testAThemeThatIsNotInstalledIsReportedAsSkipped(): void
    {
        $result = $this->generate(themes: ['frontend/Nebula/Nft', 'frontend/Vendor/Gone']);

        $this->assertSame(['frontend/Vendor/Gone'], $result['skippedThemes']);
        $this->assertArrayHasKey('frontend/Nebula/Nft', $result['themes']);
    }

    /** The generated directory is created rather than assumed — a fresh theme has no `generated/`. */
    public function testTheGeneratedDirectoryIsCreatedWhenItIsNotThere(): void
    {
        $this->assertDirectoryDoesNotExist($this->themeDir() . '/web/css/generated');

        $this->generate();

        $this->assertDirectoryExists($this->themeDir() . '/web/css/generated');
    }

    // ── the scanned-only mode ──────────────────────────────────────────────────────────────────

    /**
     * The mode that keeps a developer from committing a shorter `@source` list than production
     * needs. A dev checkout has only some modules installed, so regenerating the module artefacts
     * there would quietly delete other people's modules from the build.
     */
    public function testScannedOnlyLeavesTheModuleArtefactsUntouched(): void
    {
        $this->makeModule('Vendor_Widget', ['view/adminhtml/component' => []]);
        $this->generate();
        $before = $this->read('nebula-source.css');

        // The module stays on disk: "no discovery was attempted" is only visible when there IS
        // something to discover.
        $result = $this->generate(scannedOnly: true);

        $this->assertSame($before, $this->read('nebula-source.css'), 'Not rewritten, so nothing is lost.');
        $this->assertSame(0, $result['modules'], 'And no discovery was even attempted.');
        $this->assertSame('', $result['manifest']);
        $this->assertSame([], $result['themes']);
        $this->assertTrue($result['scannedOnly']);
    }

    /** It still refreshes the safelist, which is the whole point of running it. */
    public function testScannedOnlyStillRewritesTheSafelist(): void
    {
        $this->generate(classes: ['old-1']);
        $this->generate(classes: ['new-2'], scannedOnly: true);

        $safelist = $this->read('tailwind-scanned.txt');
        $this->assertStringContainsString('new-2', $safelist);
        $this->assertStringNotContainsString('old-1', $safelist);
    }

    /** And it leaves the manifest on disk alone rather than truncating it. */
    public function testScannedOnlyDoesNotTouchTheManifest(): void
    {
        $this->makeModule('Vendor_Widget', ['view/adminhtml/component' => []]);
        $this->generate();
        $before = (string) file_get_contents($this->root . '/app/etc/nebula-tailwind.json');

        $this->generate(scannedOnly: true);

        $this->assertSame($before, (string) file_get_contents($this->root . '/app/etc/nebula-tailwind.json'));
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /** @var list<string> */
    private array $scannedRoots = [];

    private function themeDir(): string
    {
        return $this->root . '/app/design/frontend/Nebula/Nft';
    }

    /**
     * @param array<string, array<string, string>|array{}> $dirs relative dir => (filename => contents)
     */
    private function makeModule(string $code, array $dirs): void
    {
        foreach ($dirs as $dir => $files) {
            $path = $this->root . '/app/code/' . $code . '/' . $dir;
            mkdir($path, 0o777, true);
            foreach ($files as $name => $contents) {
                file_put_contents($path . '/' . $name, $contents);
            }
        }
    }

    /**
     * @param list<string> $sources opt-in sources an observer contributes
     * @param list<string> $classes what the scanner harvests
     * @param list<string> $themes theme codes to target
     * @param list<string> $extraModules companion module codes
     * @return array<string, mixed>
     */
    private function generate(
        array $sources = [],
        array $classes = [],
        array $themes = ['frontend/Nebula/Nft'],
        array $extraModules = [],
        bool $scannedOnly = false
    ): array {
        // The theme always exists; every test needs somewhere to write to.
        if (!is_dir($this->themeDir() . '/Magento_Theme/templates')) {
            mkdir($this->themeDir() . '/Magento_Theme/templates', 0o777, true);
        }

        $modulePaths = [];
        foreach (glob($this->root . '/app/code/*') ?: [] as $path) {
            $modulePaths[basename($path)] = $path;
        }
        // Reversed on purpose. `glob()` hands them back alphabetical, so a registrar that mirrored
        // it would leave the generator's own sort with nothing to do and untested.
        $modulePaths = array_reverse($modulePaths, true);

        $registrar = $this->createStub(ComponentRegistrar::class);
        $registrar->method('getPaths')->willReturnCallback(
            static fn (string $type): array => $type === ComponentRegistrar::MODULE ? $modulePaths : []
        );
        $registrar->method('getPath')->willReturnCallback(
            fn (string $type, string $name): ?string => match (true) {
                $type === ComponentRegistrar::THEME && $name === 'frontend/Nebula/Nft' => $this->themeDir(),
                $type === ComponentRegistrar::MODULE => $modulePaths[$name] ?? null,
                default => null,
            }
        );

        $eventManager = $this->createStub(EventManager::class);
        $eventManager->method('dispatch')->willReturnCallback(
            static function (string $event, array $data = []) use ($sources): void {
                if ($event === 'nebula_tailwind_generate_before' && isset($data['config'])) {
                    /** @var DataObject $transport */
                    $transport = $data['config'];
                    $transport->setData('sources', $sources);
                }
            }
        );

        $directoryList = $this->createStub(DirectoryList::class);
        $directoryList->method('getRoot')->willReturn($this->root);
        $directoryList->method('getPath')->willReturnCallback(
            fn (string $code): string => $this->root . '/app/etc'
        );

        $scanner = $this->createStub(TemplateClassScanner::class);
        $scanner->method('scan')->willReturnCallback(
            function (array $roots) use ($classes): array {
                $this->scannedRoots = array_values($roots);

                return $classes;
            }
        );
        // `files()` answers truthfully even though `scan()` is controlled: the generator hashes
        // what this returns, so a double that answered "no files" would make every fingerprint
        // assertion pass against a fingerprint of nothing.
        $scanner->method('files')->willReturnCallback(
            static fn (array $roots): array => self::templateFilesUnder($roots)
        );

        return (new SourceGenerator(
            $registrar,
            $eventManager,
            new FileDriver(),
            $directoryList,
            $scanner,
            $themes,
            $extraModules
        ))->generate($scannedOnly);
    }

    private function read(string $file): string
    {
        return (string) file_get_contents($this->themeDir() . '/web/css/generated/' . $file);
    }

    private function removeTree(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $path . '/' . $entry;
            is_dir($child) && !is_link($child) ? $this->removeTree($child) : @unlink($child);
        }
        @rmdir($path);
    }
}
