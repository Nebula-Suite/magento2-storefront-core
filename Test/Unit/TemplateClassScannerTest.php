<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Magento\Framework\Filesystem\Driver\File as FileDriver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\Model\Tailwind\TemplateClassScanner;

/**
 * The scanner that decides which Tailwind utilities survive the build.
 *
 * `@tailwindcss/vite` scans only what is inside the Vite root, so every utility used solely in a
 * `.phtml` — which is all of them, since the templates live outside `web/` — was purged from the
 * served bundle. That is the root cause behind a run of default-skin render bugs, previously patched
 * by hand in a safelist file. This scanner harvests the tokens the markup genuinely carries so the
 * generator can write them somewhere the build will look.
 *
 * Which makes its two gates the whole design, and they pull in opposite directions. Harvest too
 * little and a utility silently vanishes from the storefront — the failure that started this. Harvest
 * everything and the safelist fills with prose, URLs and CSS values; Tailwind emits no rule for
 * those, so it is not a correctness failure, but it is what made the previous hand-maintained list
 * unreadable.
 *
 * So: a quoted literal qualifies only when **every** token looks like a class **and at least one**
 * carries a utility marker. That single rule is what catches the three ways Magento markup hides
 * classes from a static attribute — Alpine `:class` bindings, `x-bind:class`, and PHP class-string
 * variables assigned then echoed, the pattern behind the swatch-dot and card-spacing bugs. A second
 * gate drops CSS *values* that are class-list shaped and slip through, while keeping real
 * arbitrary-value utilities whose parens live inside brackets.
 */
class TemplateClassScannerTest extends TestCase
{
    private const ROOT = '/var/www/theme/Magento_Theme/templates';
    private const LAYOUT = '/var/www/theme/Magento_Theme/layout';

    // ── static class attributes ────────────────────────────────────────────────────────────────

    public function testAStaticClassAttributeIsHarvestedWholesale(): void
    {
        $tokens = $this->scan('<div class="flex items-center gap-4">');

        $this->assertSame(['flex', 'gap-4', 'items-center'], $tokens);
    }

    /**
     * A static attribute is a class list by definition, so its tokens are taken without the marker
     * gate — a lone `flex` in one is a real utility and must survive.
     */
    public function testASingleWordUtilityInAStaticAttributeIsKept(): void
    {
        $this->assertSame(['flex'], $this->scan('<div class="flex">'));
    }

    #[DataProvider('quoteStyleProvider')]
    public function testAStaticAttributeIsFoundWhicheverQuotesItUses(string $markup): void
    {
        $this->assertContains('gap-4', $this->scan($markup));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function quoteStyleProvider(): array
    {
        return [
            'double quotes' => ['<div class="gap-4">'],
            'single quotes' => ["<div class='gap-4'>"],
            'spaced around the equals' => ['<div class = "gap-4">'],
        ];
    }

    /**
     * An inline PHP echo inside a class attribute is stripped before tokenising, so a server
     * fragment cannot leak into the safelist as a class name.
     */
    #[DataProvider('inlinePhpProvider')]
    public function testInlinePhpInsideAClassAttributeIsNotHarvested(string $markup): void
    {
        $this->assertSame(['card', 'gap-4'], $this->scan($markup));
    }

    /**
     * The second case is the one that matters: `echo` is a perfectly class-shaped token, so without
     * the strip it lands in the safelist. A fragment that only contains `<?=` and `$vars` is thrown
     * out by the token shape anyway.
     *
     * @return array<string, array{0: string}>
     */
    public static function inlinePhpProvider(): array
    {
        return [
            'a short echo' => ['<div class="card <?= $escaper->escapeHtmlAttr($extra) ?> gap-4">'],
            'a full open tag, whose keywords are class-shaped' => ['<div class="card <?php echo $extra; ?> gap-4">'],
        ];
    }

    // ── the literals a static attribute misses ─────────────────────────────────────────────────

    /**
     * The three carriers this scanner exists for. None of them is a static `class=` attribute, and
     * each was behind a shipped render bug.
     *
     * @param list<string> $expected
     */
    #[DataProvider('hiddenClassProvider')]
    public function testClassesHiddenOutsideAStaticAttributeAreStillFound(string $markup, array $expected): void
    {
        $this->assertSame($expected, $this->scan($markup));
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function hiddenClassProvider(): array
    {
        return [
            'an Alpine :class binding' => [
                '<div :class="selected ? \'ring-2 ring-accent\' : \'ring-0\'">',
                ['ring-0', 'ring-2', 'ring-accent'],
            ],
            'an x-bind:class binding' => [
                '<div x-bind:class="\'text-sm font-medium\'">',
                ['font-medium', 'text-sm'],
            ],
            'a PHP class-string variable, the swatch-dot pattern' => [
                '<?php $dotShape = $pdp ? \'h-9 w-9 rounded-full\' : \'h-7 w-7 rounded-full\'; ?>',
                ['h-7', 'h-9', 'rounded-full', 'w-7', 'w-9'],
            ],
            // Issue #58 forms inside an Alpine binding: the single-quoted pass harvests
            // them, and `[` is the marker that qualifies the literal.
            'an Alpine :class binding carrying arbitrary variants' => [
                '<div :class="open ? \'data-[state=open]:block [&>span]:mb-4\' : \'\'">',
                ['[&>span]:mb-4', 'data-[state=open]:block'],
            ],
        ];
    }

    /**
     * Nested quotes are harvested from both levels. A single alternation would let the outer
     * double-quoted match swallow the inner single-quoted class list, which is exactly the shape an
     * Alpine binding has.
     */
    public function testBothLevelsOfANestedQuoteAreHarvested(): void
    {
        $tokens = $this->scan('<div class="base-card" :class="open ? \'shadow-lg\' : \'shadow-sm\'">');

        $this->assertSame(['base-card', 'shadow-lg', 'shadow-sm'], $tokens);
    }

    // ── the marker gate ────────────────────────────────────────────────────────────────────────

    /**
     * A literal with no utility marker in any token is prose, and prose is what filled the old
     * hand-maintained safelist. Nothing here carries a `-`, `:`, `/` or `[`.
     */
    #[DataProvider('proseProvider')]
    public function testALiteralWithNoUtilityMarkerIsIgnored(string $markup): void
    {
        $this->assertSame([], $this->scan($markup));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function proseProvider(): array
    {
        return [
            'an aria label' => ['<button aria-label="Close">'],
            'a data role' => ['<div data-role="swatch">'],
            'a JS identifier' => ['<div x-data="productGallery">'],
            'a sentence' => ['<span title="Add to cart">'],
            // A bang is a valid token shape (`!mt-4`) but NOT a marker: an Alpine
            // negation is indistinguishable from a leading-important utility, and
            // `visible` IS a utility — marking on `!` was measured to ship a phantom
            // `visibility:visible!important` rule from this exact literal (#58).
            'an Alpine negation' => ['<svg x-show="!visible">'],
            'a negated store flag in a PHP string' => ['<?php $show = \'!dark\'; ?>'],
            'a sentence ending in an exclamation' => ['<h1 title="Thank you for your purchase!">'],
        ];
    }

    /**
     * One non-class-like token disqualifies the whole literal, because a literal is either a class
     * list or it is not.
     */
    #[DataProvider('notAClassListProvider')]
    public function testOneUnclasslikeTokenDisqualifiesTheWholeLiteral(string $markup): void
    {
        $this->assertSame([], $this->scan($markup));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function notAClassListProvider(): array
    {
        return [
            // `$extra` cannot be a class name, so the whole literal goes — including the token
            // beside it that could have been one.
            'a PHP variable beside a real class' => ['<div data-x="gap-4 $extra">'],
            // And this is why the sentence below survives the marker gate but not this one: `2-3`
            // starts with a digit, and a class name cannot.
            'a sentence containing a numeric range' => ['<p title="Ships in 2-3 days.">'],
        ];
    }

    /**
     * **The gate's docblock overstates it, and this is what it actually does.**
     *
     * It claims the marker requirement "rejects prose, URLs, aria labels, data-roles, and JS
     * identifiers (none carry a utility marker)". Aria labels, data-roles and JS identifiers are
     * indeed rejected — the cases above. URLs and hyphenated prose are NOT: a URL carries both `:`
     * and `/`, which are markers, and every character in it is allowed by the token shape, which
     * also permits commas and full stops. So both pass and land in the safelist.
     *
     * It is clutter rather than breakage — Tailwind emits no rule for `https://example.test/a-b/c`
     * — but it is exactly the clutter this class was written to reduce, and the comment says it does
     * not happen. Pinned as it behaves; narrowing the shape is a change to what gets harvested and
     * therefore the owner's call.
     *
     * @param string $markup
     * @param list<string> $expected
     */
    #[DataProvider('overCollectedProvider')]
    public function testTheMarkerGateAlsoAdmitsUrlsAndHyphenatedProse(string $markup, array $expected): void
    {
        $this->assertSame($expected, $this->scan($markup));
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function overCollectedProvider(): array
    {
        return [
            'a URL beside a real class' => [
                '<a class="underline" href="https://example.test/a-b/c">link</a>',
                ['https://example.test/a-b/c', 'underline'],
            ],
            'hyphenated prose' => [
                '<span title="Well-made goods, shipped today">',
                ['Well-made', 'goods,', 'shipped', 'today'],
            ],
        ];
    }

    /**
     * **And it admits identifiers that are not classes at all** — measured 2026-08-17, working
     * P3-B9.
     *
     * The docblock's list of what the marker gate rejects says "JS identifiers". A camelCase one,
     * yes. But this estate names things in kebab-case everywhere, and a hyphen IS a utility marker,
     * so a DOM id, a `localStorage` key and an Alpine event name all sail through — `qty-tip`,
     * `form-validate`, `nft-color-mode`, `nft-msrp-open`.
     *
     * That is not theoretical clutter. Those tokens reached `skin:parity`'s UNSTYLED advisory,
     * which reports what "no skin styles", and 13 of the 17 entries it carried for weeks were this:
     * ids and keys being asked whether they had CSS. The advisory now separates them, and this
     * pins why it has to.
     *
     * Still not narrowed here. Over-collecting is safe by design — Tailwind emits no rule for a
     * token that is not a utility — and under-collecting silently drops a class from the served
     * bundle, which is the failure this whole class exists to prevent.
     *
     * @param string $markup
     * @param list<string> $expected
     */
    #[DataProvider('nonClassIdentifierProvider')]
    public function testTheMarkerGateAlsoAdmitsIdsKeysAndEventNames(string $markup, array $expected): void
    {
        $this->assertSame($expected, $this->scan($markup));
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function nonClassIdentifierProvider(): array
    {
        return [
            // A hyphen is a marker, and an id is a quoted string literal like any other.
            'a DOM id' => ['<span id="qty-tip">', ['qty-tip']],
            'a form id Magento validation binds to' => ['<form id="form-validate">', ['form-validate']],
            'a localStorage key in an inline script' => [
                "<script>localStorage.getItem('nft-color-mode')</script>",
                ['nft-color-mode'],
            ],
            'an Alpine event name' => [
                '<button @click="$dispatch(\'nft-msrp-open\')">',
                ['nft-msrp-open'],
            ],
            // The one shape that IS rejected, and the reason the docblock's claim reads as true:
            // a camelCase identifier carries no marker and has a capital.
            'a camelCase JS identifier' => ['<script>var qtyTip = 1;</script>', []],
            // Admitted by `/` alone, and by `[` alone. Both are worth naming, because in the real
            // scanned corpus NOTHING ELSE is: measured 2026-08-17, 49 tokens are admitted by `/`
            // as their only marker and 15 by `[`, and every one of the 64 is a route, a MIME type
            // or a form field name. No real utility in this corpus depends on either marker —
            // a fraction (`w-1/2`), an opacity (`bg-black/50`) and an arbitrary value
            // (`text-[11px]`) all carry a hyphen as well. Dropping the two would therefore cost
            // nothing here and remove 64 junk tokens; it is still a change to WHAT GETS
            // HARVESTED, so it is recorded rather than taken.
            'a controller route' => ['<form action="catalog/product_compare/add">', ['catalog/product_compare/add']],
            'a form field name' => ['<input name="payment[method]">', ['payment[method]']],
        ];
    }

    /**
     * Alpine attribute and event names are class-shaped and hyphen-marked, so a quoted
     * literal holding one (a PHP array key, an option map) used to land in the safelist —
     * `x-model` shipped in it as live evidence (#113). Dropped from the literal path only;
     * a static class attribute stays exempt, because there anything is a class by
     * definition and `x-`-prefixed CSS class names are legal.
     *
     * @param string $markup
     * @param list<string> $expected
     */
    #[DataProvider('alpineNameProvider')]
    public function testAlpineNamesInLiteralsAreDropped(string $markup, array $expected): void
    {
        $this->assertSame($expected, $this->scan($markup));
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function alpineNameProvider(): array
    {
        return [
            'an attribute name as a PHP array key' => [
                '<?php $opts = [\'x-show\' => $expr]; ?>',
                [],
            ],
            'x-model in an option map' => [
                '<?php $bind = \'x-model\'; ?>',
                [],
            ],
            'a data attribute appended to a tag' => [
                '<?php $attrs = \' data-peek\'; ?>',
                [],
            ],
            'a variant on a data attribute still harvests' => [
                '<?php $x = \'data-[open]:flex\'; ?>',
                ['data-[open]:flex'],
            ],
            'an event name' => [
                "<button data-x=\"'@click.outside'\">",
                [],
            ],
            'a real class beside an Alpine name still harvests' => [
                '<?php $x = \'x-cloak mt-4\'; ?>',
                ['mt-4'],
            ],
            'a static attribute stays exempt' => [
                '<div class="x-large">',
                ['x-large'],
            ],
        ];
    }

    // ── the CSS-value gate ─────────────────────────────────────────────────────────────────────

    /**
     * Inline styles and JSON labels are class-list shaped and carry markers, so they pass the first
     * gate. Tailwind emits no rule for them, so this is clutter rather than breakage — but it is the
     * clutter that made the previous list unreadable.
     *
     * @param string $markup
     * @param list<string> $expected
     */
    #[DataProvider('cssValueProvider')]
    public function testCssValuesAndLabelsAreDropped(string $markup, array $expected): void
    {
        $this->assertSame($expected, $this->scan($markup));
    }

    /**
     * @return array<string, array{0: string, 1: list<string>}>
     */
    public static function cssValueProvider(): array
    {
        return [
            'an inline custom property' => ['<div class="p-4" style="color: var(--color-fg)">', ['p-4']],
            'a label ending in a colon' => ['<span>{"label": "Price:"}</span>', []],
            'a parenthesised label' => ['<span>{"label": "Number(s):"}</span>', []],
            'a bare calc' => ['<div style="width: calc(100% - 2rem)">', []],
            'a stray closing paren from a hand edit' => ['<div class="p-4 rotate-45)">', ['p-4']],
        ];
    }

    /**
     * The gate runs on the static-attribute path as well, not only on quoted literals — a template
     * that concatenates a broken class string puts CSS-value shapes straight into `class=`.
     */
    public function testTheCssValueGateAlsoAppliesInsideAStaticAttribute(): void
    {
        $this->assertSame(['p-4'], $this->scan('<div class="p-4 color: var(--color-fg)">'));
    }

    /**
     * And the utilities that legitimately carry parens survive, because theirs live inside a `[…]`
     * segment. Dropping these would purge exactly the arbitrary-value utilities that are hardest to
     * notice missing.
     *
     * @param string $token
     */
    #[DataProvider('arbitraryValueProvider')]
    public function testArbitraryValueUtilitiesWithParensSurvive(string $token): void
    {
        $this->assertSame([$token], $this->scan('<div class="' . $token . '">'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function arbitraryValueProvider(): array
    {
        return [
            'a calc width' => ['max-w-[calc(100vw-2rem)]'],
            'a custom property background' => ['bg-[var(--color-primary)]'],
            'a min-height' => ['min-h-[2.5rem]'],
            'an exact font size' => ['text-[11px]'],
        ];
    }

    // ── the token shape ────────────────────────────────────────────────────────────────────────

    /**
     * The syntax a real Tailwind class can take. Every one of these has to survive, because each is
     * a shape a template actually uses.
     *
     * @param string $token
     */
    #[DataProvider('validTokenProvider')]
    public function testEveryShapeATailwindClassTakesIsKept(string $token): void
    {
        $this->assertSame([$token], $this->scan('<div class="' . $token . '">'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validTokenProvider(): array
    {
        return [
            'a breakpoint variant' => ['lg:grid-cols-2'],
            'a state variant' => ['hover:bg-accent'],
            'a fraction' => ['w-1/2'],
            'an opacity modifier' => ['bg-muted/10'],
            'a negative utility' => ['-me-1'],
            'a nested variant' => ['md:hover:text-lg'],
            'an important utility, which Tailwind 4 writes trailing' => ['block!'],
            // The four forms issue #58 found silently dropped. Each measured against
            // Tailwind 4.3.3: all four generate a rule, including the leading bang,
            // which an earlier version of this suite pinned as "Tailwind 3 syntax" —
            // wrongly, since v4 still compiles `!mt-4` to an !important rule.
            'an arbitrary variant' => ['[&>span]:mb-4'],
            'an arbitrary property' => ['[mask-type:luminance]'],
            'an attribute-selector variant' => ['data-[state=open]:block'],
            'an important utility, leading form' => ['!mt-4'],
            'a container query variant' => ['@md:flex'],
            'a 2xl breakpoint' => ['2xl:flex'],
        ];
    }

    /**
     * Things that are not classes, in a static attribute where the marker gate does not apply — so
     * the token shape is the only thing rejecting them.
     *
     * @param string $token
     */
    #[DataProvider('invalidTokenProvider')]
    public function testThingsThatAreNotClassesAreRejectedByShape(string $token): void
    {
        $this->assertSame([], $this->scan('<div class="' . $token . '">'));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidTokenProvider(): array
    {
        return [
            'a number' => ['2'],
            'a PHP variable' => ['$classes'],
            'a leading digit that is not a breakpoint' => ['2px:flex'],
            'punctuation' => ['?'],
            'an at-rule' => ['@media'],
            'a bare at sign' => ['@'],
            'a lone bang' => ['!'],
            'an equals outside brackets, which only a bracket segment may carry' => ['state=open'],
            'an angle bracket outside brackets' => ['a>b'],
            'a double bang' => ['!!block'],
        ];
    }

    // ── layout XML, the carrier issue #59 adds ─────────────────────────────────────────────────

    /**
     * Layout XML renders classes through exactly two things, and both are harvested:
     * the `htmlClass` attribute and the `css_class`/`html_class` argument. A utility
     * used only there previously compiled nowhere — `htmlClass="pt-[12343px]"` rendered
     * the class into the DOM and generated no rule.
     */
    public function testLayoutXmlClassCarriersAreHarvested(): void
    {
        $tokens = $this->scanLayout(<<<'XML'
            <page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
                <body>
                    <container name="wrap" htmlTag="div" htmlClass="pt-[12343px] category-view"/>
                    <referenceBlock name="cart">
                        <arguments>
                            <argument name="css_class" xsi:type="string">gap-4</argument>
                            <argument name="html_class" xsi:type="string">cart-summary</argument>
                        </arguments>
                    </referenceBlock>
                </body>
            </page>
            XML);

        $this->assertSame(['cart-summary', 'category-view', 'gap-4', 'pt-[12343px]'], $tokens);
    }

    /**
     * In layout XML `class="…"` is a PHP class or virtual type, not CSS — and a block
     * alias is perfectly class-shaped, so running the `.phtml` extraction over XML would
     * put PHP identifiers in the safelist. Only the two real carriers are read; every
     * other attribute and argument stays out.
     */
    public function testLayoutXmlPhpClassAndOtherArgumentsAreNotHarvested(): void
    {
        $tokens = $this->scanLayout(<<<'XML'
            <page>
                <body>
                    <block class="header-block" name="x" template="Magento_Theme::html/header.phtml">
                        <arguments>
                            <argument name="label" xsi:type="string" translate="true">My-Label</argument>
                        </arguments>
                    </block>
                </body>
            </page>
            XML);

        $this->assertSame([], $tokens);
    }

    /**
     * A parser keeps comments out of the harvest by construction. A regex would not,
     * and a class name written in a comment becoming the only reason it compiles is the
     * T-04/#43 phantom-rule mechanism.
     */
    public function testLayoutXmlCommentsAreNotHarvested(): void
    {
        $tokens = $this->scanLayout(
            '<page><body><!-- htmlClass="lg:grid-cols-2" --><container name="a" htmlClass="kept-1"/></body></page>'
        );

        $this->assertSame(['kept-1'], $tokens);
    }

    /**
     * A file that does not parse contributes nothing rather than failing the generate.
     * Layout validity is the layout loader's job; the safelist just has nothing to read.
     */
    public function testAMalformedLayoutXmlContributesNothing(): void
    {
        $this->assertSame([], $this->scanLayout('<page><container htmlClass="dropped-1"'));
    }

    /** The token gates apply to XML values exactly as to a static class attribute. */
    public function testTheTokenGatesApplyToLayoutXmlValues(): void
    {
        $tokens = $this->scanLayout(
            '<page><container name="a" htmlClass="p-4 color: var(--color-fg) $bad"/></page>'
        );

        $this->assertSame(['p-4'], $tokens);
    }

    /**
     * The layout dir is derived from a templates root only — an arbitrary root has no
     * layout sibling, and an `.xml` inside the templates dir itself is not a carrier.
     */
    public function testXmlIsReadOnlyFromTheLayoutSibling(): void
    {
        $tokens = $this->scanFiles([
            self::ROOT . '/a.phtml' => '<div class="kept-2">',
            self::ROOT . '/widget.xml' => '<page><container name="a" htmlClass="ignored-5"/></page>',
        ]);

        $this->assertSame(['kept-2'], $tokens);
    }

    /**
     * `files()` reports the layout XMLs it reads, because the staleness digest is
     * computed from that list — a scanned file missing from it could go stale silently.
     */
    public function testLayoutFilesAreReportedByFiles(): void
    {
        $scanner = $this->scanner([
            self::ROOT => [self::ROOT . '/a.phtml' => '<div class="x-1">'],
            self::LAYOUT => [self::LAYOUT . '/default.xml' => '<page/>'],
        ]);

        $this->assertSame(
            [self::LAYOUT . '/default.xml', self::ROOT . '/a.phtml'],
            $scanner->files([self::ROOT])
        );
    }

    // ── what is scanned ────────────────────────────────────────────────────────────────────────

    /**
     * Templates and variant manifests, the two carriers the retired `@source` globs covered — a
     * variant's `classes` value is a wrapper utility list and nothing else reads it.
     */
    public function testBothTemplatesAndVariantManifestsAreRead(): void
    {
        $tokens = $this->scanFiles([
            self::ROOT . '/product/card.phtml' => '<div class="rounded-lg">',
            self::ROOT . '/variants/card/minimal.json' => '{"classes": "border-0 shadow-none"}',
        ]);

        $this->assertSame(['border-0', 'rounded-lg', 'shadow-none'], $tokens);
    }

    /**
     * A variant's `classes` string is a literal, and one unreadable token used to disqualify all of
     * it: a container-query variant (`@md:`) or a `2xl:` breakpoint made the whole string vanish
     * from the safelist, with nothing erroring.
     *
     * @param string[] $expected
     */
    #[DataProvider('leadingAtOrDigitProvider')]
    public function testAManifestClassStringSurvivesATokenStartingWithAtOrDigit(string $classes, array $expected): void
    {
        $tokens = $this->scanFiles([
            self::ROOT . '/variants/header/wide.json' => '{"classes": "' . $classes . '"}',
        ]);

        $this->assertSame($expected, $tokens);
    }

    /**
     * @return array<string, array{0: string, 1: string[]}>
     */
    public static function leadingAtOrDigitProvider(): array
    {
        return [
            'a container query variant' => ['flex @md:grid-cols-2', ['@md:grid-cols-2', 'flex']],
            'an arbitrary container query' => ['flex @[400px]:hidden', ['@[400px]:hidden', 'flex']],
            'a 2xl breakpoint' => ['flex 2xl:grid-cols-4', ['2xl:grid-cols-4', 'flex']],
            'a 3xl breakpoint' => ['p-2 3xl:p-8', ['3xl:p-8', 'p-2']],
        ];
    }

    /** And nothing else — a stylesheet or a script beside them is not a class carrier. */
    public function testOtherFilesAreNotRead(): void
    {
        $tokens = $this->scanFiles([
            self::ROOT . '/a.phtml' => '<div class="kept-1">',
            self::ROOT . '/b.css' => '.ignored-1 { color: red }',
            self::ROOT . '/c.js' => "const x = 'ignored-2 ignored-3';",
            self::ROOT . '/d.phtml.bak' => '<div class="ignored-4">',
        ]);

        $this->assertSame(['kept-1'], $tokens);
    }

    /**
     * A class attribute wrapped over several lines, which is how any template with more than a
     * handful of utilities is actually written. Splitting on a literal space rather than on
     * whitespace would fuse a whole line into one unusable token and drop every class on it.
     */
    public function testAClassAttributeWrappedOverSeveralLinesIsSplitProperly(): void
    {
        $tokens = $this->scan(
            "<div class=\"flex items-center\n           gap-4 rounded-lg\n\t   shadow-sm\">"
        );

        $this->assertSame(['flex', 'gap-4', 'items-center', 'rounded-lg', 'shadow-sm'], $tokens);
    }

    public function testTemplatesAreFoundAtAnyDepth(): void
    {
        $tokens = $this->scanFiles([
            self::ROOT . '/a.phtml' => '<div class="top-level">',
            self::ROOT . '/product/view/gallery/thumb.phtml' => '<div class="deep-6">',
        ]);

        $this->assertSame(['deep-6', 'top-level'], $tokens);
    }

    /** Several roots are scanned into one set, which is how the theme and its parent both count. */
    public function testEveryRootContributesToOneSet(): void
    {
        $scanner = $this->scanner([
            '/root-a' => ['/root-a/x.phtml' => '<div class="from-a">'],
            '/root-b' => ['/root-b/y.phtml' => '<div class="from-b">'],
        ]);

        $this->assertSame(['from-a', 'from-b'], $scanner->scan(['/root-a', '/root-b']));
    }

    /**
     * A root that is not there is skipped rather than read. The theme's parent may not exist, and a
     * generate step that fataled on that would block every build.
     */
    public function testARootThatDoesNotExistIsSkipped(): void
    {
        $scanner = $this->scanner(['/root-a' => ['/root-a/x.phtml' => '<div class="from-a">']]);

        $this->assertSame(['from-a'], $scanner->scan(['/root-a', '/not-there']));
        $this->assertSame(['/root-a'], $this->directoriesRead);
    }

    public function testNoRootsIsAnEmptySet(): void
    {
        $this->assertSame([], $this->scanner([])->scan([]));
    }

    // ── the shape of the answer ────────────────────────────────────────────────────────────────

    /**
     * De-duplicated and sorted, because the output is a generated file that gets committed: an
     * unstable order would show every build as a diff.
     */
    public function testTheSetIsDeduplicatedAndSorted(): void
    {
        $tokens = $this->scanFiles([
            self::ROOT . '/a.phtml' => '<div class="z-10 gap-4 z-10">',
            self::ROOT . '/b.phtml' => '<div class="gap-4 items-center">',
        ]);

        $this->assertSame(['gap-4', 'items-center', 'z-10'], $tokens);
    }

    /** Sorted as strings, so the order does not depend on how a number reads. */
    public function testTheOrderIsStringOrderRatherThanNumeric(): void
    {
        $tokens = $this->scan('<div class="z-10 z-9 z-100">');

        $this->assertSame(['z-10', 'z-100', 'z-9'], $tokens);
    }

    // ── Harness ─────────────────────────────────────────────────────────────────────────────────

    /** @var list<string> */
    private array $directoriesRead = [];

    /**
     * @return list<string>
     */
    private function scan(string $markup): array
    {
        return $this->scanFiles([self::ROOT . '/a.phtml' => $markup]);
    }

    /**
     * @param array<string, string> $files path => contents
     * @return list<string>
     */
    private function scanFiles(array $files): array
    {
        return $this->scanner([self::ROOT => $files])->scan([self::ROOT]);
    }

    /**
     * Scan a templates root whose module also ships one layout XML.
     *
     * @return list<string>
     */
    private function scanLayout(string $xml): array
    {
        $scanner = $this->scanner([
            self::ROOT => [],
            self::LAYOUT => [self::LAYOUT . '/default.xml' => $xml],
        ]);

        return $scanner->scan([self::ROOT]);
    }

    /**
     * @param array<string, array<string, string>> $roots root => (path => contents)
     */
    private function scanner(array $roots): TemplateClassScanner
    {
        $contents = [];
        foreach ($roots as $files) {
            $contents += $files;
        }

        $file = $this->createStub(FileDriver::class);
        $file->method('isDirectory')->willReturnCallback(
            static fn (string $path): bool => isset($roots[$path])
        );
        $file->method('readDirectoryRecursively')->willReturnCallback(
            function (?string $path = null) use ($roots): array {
                $this->directoriesRead[] = (string) $path;

                return array_keys($roots[$path] ?? []);
            }
        );
        $file->method('fileGetContents')->willReturnCallback(
            static fn (string $path): string => $contents[$path] ?? ''
        );

        return new TemplateClassScanner($file);
    }
}
