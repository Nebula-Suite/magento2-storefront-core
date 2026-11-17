<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Tailwind;

use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\App\Filesystem\DirectoryList;

/**
 * Phase 2 of the Tailwind plan (docs/architecture/tailwind-architecture.md).
 *
 * Discovers every module that ships Nebula CMS components (it has a
 * view/adminhtml/component or view/frontend/templates/component directory) plus any
 * module that explicitly opts in via the `nebula_tailwind_generate_before` event, and
 * writes one committed `@source` partial per target theme build:
 *   <theme>/web/css/generated/nebula-source.css
 * Each theme's app.css `@import`s that partial, so the component templates (structural
 * classes) and component JSON (design-token select values) compile from source for the
 * theme AND for any first- or third-party extension, with no theme edits and no central
 * safelist. Also writes app/etc/nebula-tailwind.json as a human-readable record.
 *
 * No dependency on Nebula_Cms: discovery is by directory convention via
 * ComponentRegistrar, so the generator works even if the CMS module is absent.
 *
 * **Installed, not enabled — and that is the policy, not an oversight.** `ComponentRegistrar`
 * answers what is on disk. A module that is present but disabled still contributes its `@source`
 * line and its classes still compile into the bundle. The alternative was considered and rejected:
 * scoping to enabled modules makes the compiled CSS depend on the module list, so disabling and
 * re-enabling a module leaves its components unstyled until somebody regenerates and rebuilds —
 * silently, because nothing errors and the markup still looks right. This estate has paid for that
 * failure mode often enough. The cost of the current rule is some dead CSS for a module nobody is
 * using; the cost of the other is a storefront that breaks on an admin toggle.
 *
 * Uninstalling still drops a module out, because the registrar stops seeing it.
 */
class SourceGenerator
{
    /** Generated template-class safelist filename (inside web/, so the served build scans it). */
    private const SCANNED_SAFELIST = 'tailwind-scanned.txt';

    /**
     * @param string[] $themeCodes target theme builds (ComponentRegistrar THEME codes)
     * @param string[] $extraTemplateModules extra module codes whose view/frontend/templates
     *        should ALSO be scanned for classes (companion modules not overridden in-theme)
     */
    public function __construct(
        private readonly ComponentRegistrar $registrar,
        private readonly EventManager $eventManager,
        private readonly FileDriver $file,
        private readonly DirectoryList $directoryList,
        private readonly TemplateClassScanner $scanner,
        private readonly array $themeCodes = ['frontend/Nebula/Nft'],
        private readonly array $extraTemplateModules = [],
        private readonly ?\Nebula\NftCore\Model\ActiveTheme $activeTheme = null
    ) {
    }

    /**
     * The DI-configured theme codes plus the active storefront theme's chain (T-06), so a child
     * theme registered on the install gets its own generated sources without a di.xml entry.
     * Codes whose theme is not on disk are skipped downstream exactly as before, so listing a
     * chain entry that ships no sources costs a "skipped" line, never a failure.
     *
     * @return string[]
     */
    private function targetThemeCodes(): array
    {
        $codes = $this->themeCodes;
        foreach ($this->activeTheme?->chainPaths() ?? [] as $path) {
            if (!in_array($path, $codes, true)) {
                $codes[] = $path;
            }
        }

        return $codes;
    }

    /**
     * @param bool $scannedOnly regenerate ONLY the template-class safelist (tailwind-scanned.txt);
     *        leave nebula-source.css and the app/etc manifest untouched. This lets a
     *        dev checkout refresh the theme safelist WITHOUT drifting nebula-source.css to whatever
     *        modules happen to be locally registered (the Nebula-CMS/storeinfo modules may be absent).
     *        Module discovery is skipped entirely, so no drift is even computed.
     * @return array{modules:int, themes:array<string,string>, manifest:string, skippedThemes:string[], scanned:array<string,int>, scannedOnly:bool}
     */
    public function generate(bool $scannedOnly = false): array
    {
        $moduleDirs = $scannedOnly ? [] : $this->collectModuleDirs();
        $extraTemplateDirs = $this->collectExtraTemplateDirs();

        $themesWritten = [];
        $skipped = [];
        $scanned = [];
        foreach ($this->targetThemeCodes() as $code) {
            $themeDir = $this->registrar->getPath(ComponentRegistrar::THEME, $code);
            if (!$themeDir || !$this->file->isDirectory($themeDir)) {
                $skipped[] = $code;
                continue;
            }
            $generatedDir = $themeDir . '/web/css/generated';
            $this->ensureDir($generatedDir);

            if (!$scannedOnly) {
                $target = $generatedDir . '/nebula-source.css';
                $this->file->filePutContents($target, $this->renderCss($generatedDir, $moduleDirs));
                $themesWritten[$code] = $target;
            }

            // Content-scan safelist: harvest the theme's own template classes (+ any
            // configured companion modules) into a scanned file INSIDE web/, so the
            // served @tailwindcss/vite build compiles template-only utilities that its
            // out-of-web/ @source globs never reach. Replaces the hand-maintained
            // web/css/tailwind-safelist.txt. See okf architecture/tailwind-content-scan.
            $themeRoots = $this->collectThemeTemplateDirs($themeDir);
            $roots = array_merge($themeRoots, $extraTemplateDirs);
            $classes = $this->scanner->scan($roots);
            $this->file->filePutContents(
                $generatedDir . '/' . self::SCANNED_SAFELIST,
                $this->renderScanned($classes, $this->fingerprint($themeDir, $themeRoots), $extraTemplateDirs !== [])
            );
            $scanned[$code] = count($classes);
        }

        $manifest = $this->directoryList->getPath(DirectoryList::CONFIG) . '/nebula-tailwind.json';
        if (!$scannedOnly) {
            $this->file->filePutContents($manifest, $this->renderManifest($moduleDirs) . "\n");
        }

        return [
            'modules' => count($moduleDirs),
            'themes' => $themesWritten,
            'manifest' => $scannedOnly ? '' : $manifest,
            'skippedThemes' => $skipped,
            'scanned' => $scanned,
            'scannedOnly' => $scannedOnly,
        ];
    }

    /**
     * The theme's own `<Vendor_Module>/templates` directories (excludes web/, etc/, …).
     *
     * @return string[]
     */
    private function collectThemeTemplateDirs(string $themeDir): array
    {
        $dirs = [];
        foreach ($this->file->readDirectory($themeDir) as $child) {
            $templates = $child . '/templates';
            if ($this->file->isDirectory($templates)) {
                $dirs[] = $templates;
            }
        }
        sort($dirs);
        return $dirs;
    }

    /**
     * `view/frontend/templates` for each configured companion module code, resolved via
     * ComponentRegistrar so the path is relocatable (dev symlink or vendor install).
     *
     * @return string[]
     */
    private function collectExtraTemplateDirs(): array
    {
        $dirs = [];
        foreach ($this->extraTemplateModules as $code) {
            $path = $this->registrar->getPath(ComponentRegistrar::MODULE, (string) $code);
            $templates = $path ? $path . '/view/frontend/templates' : null;
            if ($templates && $this->file->isDirectory($templates)) {
                $dirs[] = $templates;
            }
        }
        sort($dirs);
        return $dirs;
    }

    /**
     * Render the scanned safelist. Plain whitespace-separated tokens (the format
     * `@source` scans); a leading comment documents provenance.
     *
     * The `inputs-sha256` line is what makes staleness checkable **without Magento**. Regenerating
     * needs a booted application, and the build that consumes this file runs in CI with Node and
     * nothing else, so a check that had to re-run the generator could never run where it matters.
     * A digest of the files the scan read can be recomputed from the repository alone, and hashing
     * bytes is not a second implementation of the class grammar — which is the trap this could
     * easily have fallen into, and the one T-19 already records.
     *
     * @param string[] $classes
     * @param string $fingerprint digest of the theme template files this scan read
     * @param bool $hasExtraSources whether modules outside the theme also contributed, in which
     *        case the digest does not describe every input and a checker must say so rather than
     *        fail
     */
    private function renderScanned(array $classes, string $fingerprint, bool $hasExtraSources): string
    {
        $lines = [
            'GENERATED by `bin/magento nebula:nft-tailwind:sources` — do not edit by hand.',
            'Class tokens harvested from the theme templates (Magento_*/templates/**/*.phtml +',
            'variants + configured companion modules). Scanned via @source from web/css/sources.css,',
            'so the served @tailwindcss/vite build compiles template-only utilities its',
            'out-of-web/ @source globs cannot reach. Replaces the hand-maintained tailwind-safelist.txt.',
            'Regenerate after editing template class lists, then rebuild the theme CSS.',
            '',
            'inputs-scope: ' . ($hasExtraSources ? 'theme+extra-modules' : 'theme-only'),
            'inputs-sha256: ' . $fingerprint,
            '',
        ];
        return '# ' . implode("\n# ", $lines) . "\n" . implode("\n", $classes) . "\n";
    }

    /**
     * A digest of the theme template files the scan read.
     *
     * Path **relative to the theme** and content hash, per file, sorted. Relative because an
     * absolute one is a machine's directory layout, which is exactly what T-23 records going wrong
     * in the file next to this one.
     *
     * Only the theme's own roots. Extra module roots live outside the theme, so their relative
     * paths would depend on the install layout, and they are absent from a bare checkout anyway;
     * `inputs-scope` records that they contributed so a checker can decline rather than mislead.
     *
     * @param string[] $themeRoots
     */
    private function fingerprint(string $themeDir, array $themeRoots): string
    {
        $prefix = rtrim($themeDir, '/') . '/';
        $entries = [];

        foreach ($this->scanner->files($themeRoots) as $path) {
            $relative = str_starts_with($path, $prefix) ? substr($path, strlen($prefix)) : basename($path);
            $entries[$relative] = $relative . "\0" . hash('sha256', (string) $this->file->fileGetContents($path));
        }

        ksort($entries, SORT_STRING);

        return hash('sha256', implode("\n", $entries));
    }

    /**
     * Absolute, de-duplicated, sorted module directories to scan.
     *
     * @return string[]
     */
    private function collectModuleDirs(): array
    {
        $dirs = [];

        // Convention discovery: any module shipping Nebula component templates or definitions.
        foreach ($this->registrar->getPaths(ComponentRegistrar::MODULE) as $path) {
            if (
                $this->file->isDirectory($path . '/view/frontend/templates/component')
                || $this->file->isDirectory($path . '/view/adminhtml/component')
            ) {
                $real = $this->real($path);
                if ($real !== null) {
                    $dirs[$real] = $real;
                }
            }
        }

        // Explicit opt-in: modules that emit Tailwind classes outside a CMS component.
        // Observers append BP-relative or absolute `src` dirs to the transport.
        $transport = new DataObject(['sources' => []]);
        $this->eventManager->dispatch('nebula_tailwind_generate_before', ['config' => $transport]);
        foreach ((array) $transport->getData('sources') as $src) {
            $abs = $this->resolveSource((string) $src);
            if ($abs !== null) {
                $dirs[$abs] = $abs;
            }
        }

        $dirs = array_values($dirs);
        sort($dirs);
        return $dirs;
    }

    /**
     * The two directories a discovered module can contribute, as `@source` globs.
     *
     * Discovery accepts a module on EITHER of them, so emitting both unconditionally emits a path
     * for a directory nobody checked — which is how a freshly generated file could contain a glob
     * that resolved to nothing on the very machine that wrote it (#62). Tailwind says nothing about
     * a glob that matches nothing, so this was invisible until `tools/source-paths.mjs` started
     * failing on generated paths.
     *
     * @var array<string, string> directory to test => glob to emit
     */
    private const SOURCE_DIRS = [
        'view/frontend/templates' => 'view/frontend/templates/**/*.phtml',
        'view/adminhtml/component' => 'view/adminhtml/component/*.json',
    ];

    /**
     * @param string[] $moduleDirs
     */
    private function renderCss(string $generatedDir, array $moduleDirs): string
    {
        $base = $this->real($generatedDir) ?? $generatedDir;
        $lines = [
            '/*',
            ' * GENERATED by `bin/magento nebula:nft-tailwind:sources` — do not edit by hand.',
            ' * Tailwind @source directives for every module that ships Nebula CMS components,',
            ' * so their template + component-JSON classes compile from source.',
            ' *',
            ' * DO NOT COMMIT A FILLED-IN COPY. Every line below is a relative path from here to a',
            ' * module outside the theme package, so this file describes the machine that generated',
            ' * it: its directory layout and its installed module set. Committed, it resolves to',
            ' * nothing everywhere else — silently, because Tailwind ignores a glob that matches',
            ' * nothing. Generate it on the install you are building for and leave it uncommitted;',
            ' * tools/source-paths.mjs fails the build on any path in here that does not resolve.',
            ' *',
            ' * There is no staleness check for this file, and there cannot be one. `tailwind-scanned.txt`',
            ' * carries an `inputs-sha256` because its inputs are theme templates — files inside the',
            ' * repository, so a Node-only build can recompute the digest from the checkout alone. These',
            ' * inputs are modules OUTSIDE it, enumerated through ComponentRegistrar, and recomputing them',
            ' * needs the booted Magento the Node build does not have. The check would have to be the',
            ' * generator, and a check that has to be the generator is not a check. So an install that never',
            ' * regenerates compiles no Nebula CMS component classes and nothing can tell the difference;',
            ' * `bin/magento nebula:nft:build` regenerates and then compiles, in that order, and is the',
            ' * path that cannot go stale.',
            ' */',
        ];
        foreach ($moduleDirs as $dir) {
            $rel = $this->relativePath($base, $dir);
            foreach (self::SOURCE_DIRS as $subdir => $glob) {
                if ($this->file->isDirectory($dir . '/' . $subdir)) {
                    $lines[] = '@source "' . $rel . '/' . $glob . '";';
                }
            }
        }
        return implode("\n", $lines) . "\n";
    }

    /**
     * @param string[] $moduleDirs
     */
    private function renderManifest(array $moduleDirs): string
    {
        $root = $this->real($this->directoryList->getRoot()) ?? $this->directoryList->getRoot();
        $sources = [];
        foreach ($moduleDirs as $dir) {
            $sources[] = ['src' => $this->relativePath($root, $dir)];
        }
        return (string) json_encode(['sources' => $sources], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    private function resolveSource(string $src): ?string
    {
        if ($src === '') {
            return null;
        }
        $candidate = $this->isAbsolute($src) ? $src : $this->directoryList->getRoot() . '/' . ltrim($src, '/');
        return $this->file->isDirectory($candidate) ? $this->real($candidate) : null;
    }

    private function ensureDir(string $dir): void
    {
        if (!$this->file->isDirectory($dir)) {
            $this->file->createDirectory($dir);
        }
    }

    private function real(string $path): ?string
    {
        $real = realpath($path);
        return $real === false ? null : $real;
    }

    private function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/');
    }

    /**
     * Relative path from one absolute directory to another (both already realpath'd).
     */
    private function relativePath(string $from, string $to): string
    {
        $fromParts = explode('/', trim($from, '/'));
        $toParts = explode('/', trim($to, '/'));
        $i = 0;
        $max = min(count($fromParts), count($toParts));
        while ($i < $max && $fromParts[$i] === $toParts[$i]) {
            $i++;
        }
        $up = array_fill(0, count($fromParts) - $i, '..');
        $down = array_slice($toParts, $i);
        $rel = implode('/', array_merge($up, $down));
        return $rel === '' ? '.' : $rel;
    }
}
