<?php

declare(strict_types=1);

namespace Nebula\NftCore\Model\Tailwind;

use Magento\Framework\Filesystem\Driver\File as FileDriver;

/**
 * Extracts Tailwind class-name candidates from Magento `.phtml` templates so they
 * can be written to a scanned safelist INSIDE the Vite root (web/).
 *
 * WHY: the served build (`@tailwindcss/vite`) scans ONLY files inside the Vite root
 * (web/) plus the module graph; every `@source` glob pointing at the theme's
 * Magento_* template tree (outside web/) is silently ignored. So a utility used only
 * in a `.phtml` is purged from the served bundle — the root cause behind a string of
 * default-skin render bugs, previously patched by hand in `web/css/tailwind-safelist.txt`.
 * This scanner replaces that hand maintenance: it deterministically harvests the class
 * tokens the templates actually carry, and the generator writes them where the served
 * build WILL scan them. Tailwind then emits a rule only for tokens that are real
 * utilities, so over-collecting is safe (invalid tokens are simply ignored).
 *
 * Extraction is deliberately conservative — it reads class-bearing markup, not raw page
 * text — to keep the blast radius to classes the markup genuinely uses:
 *   - `class="…"` static attributes                    → tokenised as a class list
 *   - every single/double-quoted string LITERAL that is "class-list shaped" — i.e. every
 *     whitespace token is class-like AND at least one carries a utility marker (`- : / [`).
 *     This one gate captures the three ways Magento markup carries classes without them
 *     appearing in a static attribute: Alpine `:class`/`x-bind:class` bindings
 *     (`'ring-2 ring-accent'`), and — crucially — PHP class-string variables assigned then
 *     echoed (`$dotShape = $pdp ? 'h-9 w-9 rounded-full' : 'h-7 w-7 rounded-full'`), the
 *     pattern behind the swatch-dot / card-spacing bugs. The marker gate rejects aria labels,
 *     data-roles and camelCase JS identifiers, which carry no utility marker.
 *     It does NOT reject prose, URLs, or kebab-case identifiers, and the comment used to claim it
 *     did. A hyphen and a slash ARE markers, so `Well-made goods` and `https://x.test/a-b/c` pass;
 *     so do a DOM id (`qty-tip`), a localStorage key (`nft-color-mode`) and an Alpine event name
 *     (`nft-msrp-open`), because this estate names everything in kebab-case. Measured and pinned in
 *     TemplateClassScannerTest. It is clutter rather than breakage — Tailwind emits no rule for a
 *     token that is not a utility — but it is real: 13 of the 17 entries the skin:parity UNSTYLED
 *     advisory carried were ids and keys being asked whether they had CSS. Narrowing the shape
 *     changes WHAT GETS HARVESTED, and under-harvesting is the failure this class exists to
 *     prevent, so the gate is left generous and the consumers filter.
 * A second gate (`isCssValue`) then drops CSS-*value* noise that IS class-list shaped and so
 * slips past the marker gate — inline `style="…"` fragments and JSON label/value strings such
 * as `color: var(--color-fg)`, `Price:`, `Number(s):`. These are never valid utilities (Tailwind
 * emits no rule) so they only clutter the safelist; the gate keeps real arbitrary-value utilities
 * (`max-w-[calc(100vw-2rem)]`, `bg-[var(--x)]`) by only rejecting parens OUTSIDE a `[…]` segment.
 * PHP class strings with no utility marker at all (a lone `'flex'` in a variable) are the
 * only residual gap; such single-word utilities invariably also appear in a static
 * attribute somewhere, so they are still harvested. See okf architecture/tailwind-content-scan.
 */
class TemplateClassScanner
{
    /** Static `class="…"` / `class='…'` attributes (not `:class`/`x-bind:class`). */
    private const RE_CLASS = '/(?<![\w:-])class\s*=\s*(["\'])(.*?)\1/is';

    /**
     * Quoted string literals. Double- and single-quoted are matched in SEPARATE passes on
     * purpose: `.phtml` nests them (`:class="… 'ring-2 …' …"`), and a single alternation is
     * non-overlapping — the outer double-quoted match would swallow the inner single-quoted
     * class lists. Two independent passes recover both.
     */
    private const RE_DQ = '/"([^"\n]*)"/s';
    private const RE_SQ = "/'([^'\n]*)'/s";

    /**
     * The candidate shape checked by isClassToken() AFTER the leading important `!` is
     * stripped and every `[…]` segment is collapsed to a letter. Allows the variant /
     * fraction / modifier syntax (`min-h-[2.5rem]`, `lg:grid-cols-2`, `w-1/2`,
     * `bg-muted/10`, `-me-1`, `block!`) while rejecting PHP/JS fragments, HTML, and
     * punctuation. Must start with a letter or a leading `-` (negative utilities), or
     * with `@name:` (container-query variants, `@md:flex`; a bare `@media` or `@click` stays out; the `@[400px]:` form
     * is already `@a:` after the bracket collapse), or with a digit breakpoint (`2xl:`). `=`, `&` and `>` are deliberately absent: Tailwind accepts them
     * only INSIDE brackets, and the bracket collapse has already removed those segments.
     */
    private const RE_TOKEN = '/^-?(?:[A-Za-z]|@[A-Za-z][A-Za-z0-9_-]*:|[0-9]+xl:)[A-Za-z0-9:_\/\.\[\]%(),#!+-]*$/';

    /**
     * A utility marker: a class-list literal must carry at least one of these to qualify.
     * `!` is deliberately NOT one, although the token shape accepts it: an Alpine
     * negation (`x-show="!visible"`, `'!dark'`) and sentence-final prose
     * (`__('Thank you for your purchase!')`) are bang-carrying literals, and `visible`
     * IS a real utility — marking on `!` was measured (2026-09-10, #58) to harvest all
     * three and would have shipped a phantom `visibility:visible!important` rule. An
     * important-only literal (`'!hidden'` with no other class) is the cost, and no
     * template in the corpus writes one; an important utility beside a marker-carrying
     * class, or in a static attribute, is still harvested.
     */
    private const RE_MARKER = '/[-:\/\[]/';

    /** A `[…]` arbitrary-value segment — parens are legal INSIDE these (`[calc(100vw-2rem)]`). */
    private const RE_ARBITRARY = '/\[[^\]]*\]/';

    /**
     * An Alpine attribute or event name (`x-show`, `x-model`, `@click.outside`) or a plain data
     * attribute name (`data-peek`, as a template appends it to the tag from a PHP string). These are
     * class-shaped and hyphen-marked, so a quoted literal holding one (a PHP array key, an
     * option map) qualifies as a class list and the name lands in the safelist — `x-model`
     * shipped in it as live evidence (#113). Tailwind emits no rule for them, so this is
     * vocabulary clutter, not breakage; dropped from the LITERAL path only. A static
     * `class="…"` attribute stays exempt: there, anything is a class by definition.
     */
    private const RE_ALPINE_NAME = '/^(?:(?:x|data)-[a-z][a-z-]*|@[a-z][a-z.-]*)$/';

    public function __construct(
        private readonly FileDriver $file
    ) {
    }

    /**
     * Scan every template file under the given roots and return the de-duplicated, sorted
     * set of class-name candidates. Three carriers are read: `.phtml` (markup), `.json`
     * (style-variant manifests, whose `classes` values carry the wrapper utilities) — the
     * two the retired `@source` globs covered — and, from the layout dir beside each
     * templates root, `.xml` (issue #59: `htmlClass` and `css_class` render classes that
     * previously compiled nowhere). The class-list gate keeps JSON labels/paths out.
     *
     * @param string[] $roots absolute directories to scan recursively
     * @return string[]
     */
    public function scan(array $roots): array
    {
        $tokens = [];
        foreach ($this->files($roots) as $path) {
            $contents = $this->file->fileGetContents($path);
            $found = str_ends_with($path, '.xml')
                ? $this->extractXmlTokens($contents)
                : $this->extractTokens($contents);
            foreach ($found as $token) {
                $tokens[$token] = $token;
            }
        }

        $tokens = array_values($tokens);
        sort($tokens, SORT_STRING);
        return $tokens;
    }

    /**
     * Every file the scan reads, across all roots, sorted.
     *
     * Public because "which files were scanned" is also what a staleness check needs, and two
     * answers to that question would be one answer too many: a checker that disagreed about the
     * file set would either pass a stale safelist or fail a fresh one.
     *
     * @param string[] $roots
     * @return list<string> absolute paths
     */
    public function files(array $roots): array
    {
        $files = [];
        foreach ($roots as $root) {
            if (!$this->file->isDirectory($root)) {
                continue;
            }
            foreach ($this->templateFiles($root) as $path) {
                $files[$path] = $path;
            }
            // A module's class carriers are not only its templates: layout XML renders
            // classes too (`<container htmlClass="…">`, `<argument name="css_class">`),
            // and it lives BESIDE the templates dir — `<X>/layout` next to
            // `<X>/templates` in a theme, `view/frontend/layout` next to
            // `view/frontend/templates` in a module. Deriving the sibling here keeps
            // one rule for both callers instead of teaching every root collector about
            // a second directory. Mirrored by tools/generated-sources.mjs, which must
            // enumerate the same file set or the staleness gate lies.
            foreach ($this->layoutFiles($root) as $path) {
                $files[$path] = $path;
            }
        }

        $files = array_values($files);
        sort($files, SORT_STRING);

        return $files;
    }

    /**
     * `*.phtml` + `*.json` files under a root (recursive).
     *
     * @return string[]
     */
    private function templateFiles(string $root): array
    {
        $out = [];
        foreach ($this->file->readDirectoryRecursively($root) as $path) {
            if (str_ends_with($path, '.phtml') || str_ends_with($path, '.json')) {
                $out[] = $path;
            }
        }
        return $out;
    }

    /**
     * `*.xml` files under the layout dir beside a templates root, or none when there is
     * no such sibling.
     *
     * @return string[]
     */
    private function layoutFiles(string $root): array
    {
        if (!str_ends_with($root, '/templates')) {
            return [];
        }
        $layout = substr($root, 0, -strlen('templates')) . 'layout';
        if (!$this->file->isDirectory($layout)) {
            return [];
        }
        $out = [];
        foreach ($this->file->readDirectoryRecursively($layout) as $path) {
            if (str_ends_with($path, '.xml')) {
                $out[] = $path;
            }
        }
        return $out;
    }

    /**
     * Harvest class-name candidates from one layout XML file.
     *
     * Layout XML is parsed, not pattern-matched, and only the things that actually
     * carry CSS classes are read:
     *   - the `htmlClass` attribute (any element — `<container>` is the usual carrier);
     *   - `<argument name="css_class">` / `<argument name="html_class">` text.
     * Nothing else. In layout XML `class="…"` is a PHP class name, so the `.phtml`
     * extraction must never run here — and a parser (unlike a regex) also keeps XML
     * comments out of the harvest, which is the T-04/#43 phantom-rule mechanism.
     * A file that does not parse contributes nothing rather than failing the generate:
     * layout validity is the layout loader's job, not the safelist's.
     *
     * @return string[]
     */
    private function extractXmlTokens(string $contents): array
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($contents);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            return [];
        }

        $values = [];
        foreach ($xml->xpath('//*[@htmlClass]') ?: [] as $node) {
            $values[] = (string) $node->attributes()->htmlClass;
        }
        foreach ($xml->xpath('//argument[@name="css_class" or @name="html_class"]') ?: [] as $node) {
            $values[] = (string) $node;
        }

        $found = [];
        foreach ($values as $value) {
            foreach ($this->tokens($value) as $token) {
                if ($this->isClassToken($token) && !$this->isCssValue($token)) {
                    $found[] = $token;
                }
            }
        }

        return $found;
    }

    /**
     * Harvest class-name candidates from one template's markup.
     *
     * @return string[]
     */
    private function extractTokens(string $contents): array
    {
        $found = [];

        // 1. Static class attributes are class lists by definition — take every token
        //    (after dropping any inline PHP short-echo so a server fragment can't leak).
        if (preg_match_all(self::RE_CLASS, $contents, $matches)) {
            foreach ($matches[2] as $value) {
                $stripped = preg_replace('/<\?.*?\?>/s', ' ', $value) ?? $value;
                foreach ($this->tokens($stripped) as $token) {
                    if ($this->isClassToken($token) && !$this->isCssValue($token)) {
                        $found[] = $token;
                    }
                }
            }
        }

        // 2. Every quoted string literal that is "class-list shaped": all tokens class-like
        //    AND at least one utility marker. Captures Alpine :class bindings and PHP
        //    class-string variables ($dotShape = '…'); the marker gate rejects prose/URLs/
        //    aria labels/JS identifiers. Double- and single-quoted in separate passes so
        //    nested quotes (`:class="… 'ring-2 …' …"`) are both harvested.
        foreach ([self::RE_DQ, self::RE_SQ] as $pattern) {
            if (preg_match_all($pattern, $contents, $matches)) {
                foreach ($matches[1] as $literal) {
                    $this->collectClassList($literal, $found);
                }
            }
        }

        return $found;
    }

    /**
     * If the literal is a class list (every token class-like, ≥1 utility marker), add its
     * tokens; otherwise ignore it entirely.
     *
     * @param string[] $found accumulator (by reference)
     */
    private function collectClassList(string $literal, array &$found): void
    {
        $tokens = $this->tokens($literal);
        if ($tokens === []) {
            return;
        }
        $hasMarker = false;
        foreach ($tokens as $token) {
            if (!$this->isClassToken($token)) {
                return; // a non-class token → not a class list, skip the whole literal
            }
            if (preg_match(self::RE_MARKER, $token)) {
                $hasMarker = true;
            }
        }
        if (!$hasMarker) {
            return; // prose-like (no utility markers) → skip
        }
        foreach ($tokens as $token) {
            if (!$this->isCssValue($token) && !preg_match(self::RE_ALPINE_NAME, $token)) {
                $found[] = $token;
            }
        }
    }

    /**
     * True if the token has the shape of a Tailwind class candidate.
     *
     * Tailwind 4's grammar is wider than a bare identifier, so the shape is checked in
     * two steps rather than one regex (issue #58 — four generated forms were silently
     * dropped by the old single pattern):
     *   1. one leading `!` is stripped — the important prefix, which Tailwind 4 still
     *      generates for alongside the trailing `block!` form;
     *   2. every `[…]` segment is collapsed to a placeholder letter, so an arbitrary
     *      variant (`[&>span]:mb-4`), an arbitrary property (`[mask-type:luminance]`)
     *      and an attribute-selector variant (`data-[state=open]:block`) reduce to a
     *      plain candidate — and `=`, `&`, `>` stay legal INSIDE brackets while
     *      remaining rejected outside them.
     * The remainder must match RE_TOKEN. Proven against Tailwind's own scanner and a
     * real compile by web/tests/unit/tailwind-grammar.spec.ts in the theme package,
     * which builds the same forms and asserts each emits a rule.
     */
    private function isClassToken(string $token): bool
    {
        if (str_starts_with($token, '!')) {
            $token = substr($token, 1);
        }
        $collapsed = preg_replace(self::RE_ARBITRARY, 'a', $token) ?? $token;

        return (bool) preg_match(self::RE_TOKEN, $collapsed);
    }

    /**
     * True if the token is a CSS *value* fragment rather than a utility class — the noise
     * that slips through the class-list gate from inline `style="…"` attributes and JSON
     * label/value strings (`color: var(--color-fg)`, `Price:`, `Number(s):`). Such tokens
     * are class-list shaped (they pass RE_TOKEN and carry a `-`/`:`/`(` marker) but Tailwind
     * emits no rule for them, so keeping them only clutters the generated safelist.
     *
     * Rejects:
     *   - a trailing `:` — a CSS property name or prose label (`color:`, `Price:`, `Total:`);
     *   - a parenthesis OUTSIDE a `[…]` arbitrary-value segment — a bare CSS function call
     *     such as `var(--color-fg)` or `calc(…)`. Real Tailwind arbitrary values keep their
     *     parens INSIDE brackets (`max-w-[calc(100vw-2rem)]`, `bg-[var(--x)]`), which stay
     *     valid — the brackets are stripped before the paren check.
     */
    private function isCssValue(string $token): bool
    {
        if (str_ends_with($token, ':')) {
            return true;
        }
        $outsideBrackets = preg_replace(self::RE_ARBITRARY, '', $token) ?? $token;
        return str_contains($outsideBrackets, '(') || str_contains($outsideBrackets, ')');
    }

    /**
     * Split on whitespace into non-empty tokens.
     *
     * @return string[]
     */
    private function tokens(string $value): array
    {
        $value = trim($value);
        if ($value === '') {
            return [];
        }
        return array_values(array_filter(preg_split('/\s+/', $value) ?: [], static fn($t) => $t !== ''));
    }
}
