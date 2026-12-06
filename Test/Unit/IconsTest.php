<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\NftCore\ViewModel\Icons;

/**
 * The one view model that emits markup rather than data.
 *
 * Every call site prints it with `/* @noEscape *\/`, because escaping an `<svg>` would show the
 * source. That makes this class the escaper for its own output, and the only thing standing
 * between a template variable and the page — an Alpine expression, a Tailwind class list, a label
 * — is the `htmlspecialchars()` in `render()`. So the escaping cases below are not pedantry about
 * a static icon set; they are the contract the `@noEscape` comments are relying on.
 *
 * The other property worth a test is the one nothing in this repository would notice: an unknown
 * icon name returns an empty string. That is the right behaviour — a missing chevron should not
 * fatal a menu — and it is also indistinguishable from an icon that rendered, so `has()` exists
 * for callers that need to ask first.
 */
final class IconsTest extends TestCase
{
    #[DataProvider('knownIcons')]
    public function testEveryShippedIconRendersOneSvgWithOnePath(string $name): void
    {
        $svg = (new Icons())->render($name);

        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringEndsWith('</svg>', $svg);
        $this->assertSame(1, substr_count($svg, '<path d="'), 'the set is single-path outline icons');
        $this->assertStringNotContainsString('d=""', $svg, 'an icon with empty path data draws nothing');
        $this->assertStringContainsString('viewBox="0 0 24 24"', $svg);
        $this->assertStringContainsString('stroke="currentColor"', $svg, 'icons follow the text colour token');
    }

    /**
     * Named one by one rather than read off the class, so adding an icon is a deliberate two-line
     * change and a removed one fails here instead of silently emptying a header.
     *
     * @return array<string, array{0:string}>
     */
    public static function knownIcons(): array
    {
        $names = [
            'menu', 'close', 'search', 'user', 'cart', 'chevron-down',
            'chevron-right', 'sun', 'moon', 'heart', 'check', 'lock', 'compare', 'trash', 'pencil', 'store',
        ];

        return array_combine($names, array_map(static fn (string $n): array => [$n], $names));
    }

    public function testAnUnknownNameRendersNothingRatherThanABrokenTag(): void
    {
        $icons = new Icons();

        $this->assertSame('', $icons->render('not-an-icon'), 'a missing icon must not fatal the page it is on');
        $this->assertFalse($icons->has('not-an-icon'));
        $this->assertTrue($icons->has('cart'));
        $this->assertTrue($icons->has('lock'), 'callers such as the forced choice badge skip the icon when it is missing');
    }

    public function testTheSizeArgumentSetsBothDimensionsAndNotTheViewBox(): void
    {
        // The viewBox is the coordinate system the path data is drawn in; scaling is width/height.
        // Changing the viewBox with the size would crop every icon instead of resizing it.
        $svg = (new Icons())->render('cart', '', 48);

        $this->assertStringContainsString('width="48" height="48"', $svg);
        $this->assertStringContainsString('viewBox="0 0 24 24"', $svg);
    }

    public function testTheClassListIsEscapedBecauseTheCallSiteCannotEscapeIt(): void
    {
        $svg = (new Icons())->render('menu', 'h-6 w-6 after:content-["x"]');

        $this->assertStringContainsString('class="h-6 w-6 after:content-[&quot;x&quot;]"', $svg);
        $this->assertStringNotContainsString('content-["x"]', $svg, 'an unescaped quote ends the attribute early');
    }

    public function testAnEmptyClassEmitsNoClassAttributeAtAll(): void
    {
        $this->assertStringNotContainsString('class=', (new Icons())->render('check'));
    }

    public function testCallerAttributesAreEscapedAndKeepTheirAlpineMeaning(): void
    {
        // This is what the theme actually passes: Alpine bindings, whose values are JavaScript.
        // `&&` has to survive as `&amp;&amp;` in the source and decode back to `&&` for Alpine —
        // escaping is what makes the two compatible rather than a choice between them.
        $svg = (new Icons())->render('chevron-down', 'h-4 w-4', 24, [
            ':class' => "isOpen(3) ? 'rotate-180' : ''",
            'x-show' => 'a && b',
            'x-cloak' => '',
        ]);

        $this->assertStringContainsString(':class="isOpen(3) ? &#039;rotate-180&#039; : &#039;&#039;"', $svg);
        $this->assertStringContainsString('x-show="a &amp;&amp; b"', $svg);
        $this->assertStringContainsString('x-cloak=""', $svg, 'a valueless Alpine directive still needs the attribute');
    }

    public function testTheIconIsAlwaysDecorativeAndACallerCannotMakeItAnnounceItself(): void
    {
        // `aria-hidden="true"` is emitted BEFORE the caller's attributes, and an HTML parser keeps
        // the first of two identical attribute names and drops the rest. So neither an aria-label
        // nor an aria-hidden of the caller's own can change what a screen reader does with this
        // element: it stays hidden, and the label is never read.
        //
        // That is the right default for an icon set — the accessible name belongs on the control
        // that contains the icon, not on its decoration — but it used to be worth knowing only
        // from the source, while the docblock offered `aria-label` as the example use of $attrs.
        $svg = (new Icons())->render('cart', '', 24, ['aria-label' => 'Cart', 'aria-hidden' => 'false']);

        $this->assertSame(1, substr_count($svg, 'aria-hidden="true"'));
        $this->assertLessThan(
            strpos($svg, 'aria-label='),
            strpos($svg, 'aria-hidden="true"'),
            'the decorative attribute comes first, which is what makes it the one that wins'
        );
    }
}
