<?php

declare(strict_types=1);

namespace Nebula\NftCore\Test\Unit;

use Nebula\NftCore\Model\Css\CustomProperties;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Per-entity values reach the stylesheet only as custom properties, and no value can leave its declaration.
 */
class CustomPropertiesTest extends TestCase
{
    public function testNumbersAndValuesBecomeOneStyleAttribute(): void
    {
        $this->assertSame(
            ' style="--n:4;--rating-value:87.5%;--grid-row:2.25"',
            CustomProperties::attribute(['--n' => 4, '--rating-value' => '87.5%', '--grid-row' => 2.25])
        );
    }

    public function testEmptyAndNullValuesAreLeftOutSoTheFallbackApplies(): void
    {
        $this->assertSame('', CustomProperties::attribute(['--banner-focal' => '', '--grid-row' => null]));
        $this->assertSame(' style="--n:0"', CustomProperties::attribute(['--n' => 0, '--x' => '  ']));
    }

    /**
     * @param string $value an admin or catalog value
     * @param string $expected the attribute it renders to
     */
    #[DataProvider('hostileValues')]
    public function testAValueCannotEndTheDeclarationOrTheAttribute(string $value, string $expected): void
    {
        $this->assertSame($expected, CustomProperties::attribute(['--swatch-bg' => $value]));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function hostileValues(): array
    {
        return [
            'semicolon' => ['red;position:fixed', ' style="--swatch-bg:redpositionfixed"'],
            'quote' => ['red" onclick="x', ' style="--swatch-bg:red onclickx"'],
            'comment' => ['calc(1px/**/)', ' style="--swatch-bg:calc(1px)"'],
            'markup' => ['<b>', ' style="--swatch-bg:b"'],
        ];
    }

    public function testAUrlIsQuotedAndCannotCloseTheFunction(): void
    {
        $this->assertSame(
            ' style="--swatch-img:url(&quot;https://shop.test/a%20b%22%29.png?x=1&amp;y=2&quot;)"',
            CustomProperties::attribute(['--swatch-img' => CustomProperties::url('https://shop.test/a b").png?x=1&y=2')])
        );
        $this->assertNull(CustomProperties::url(' '));
    }

    public function testANameThatIsNotACustomPropertyIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CustomProperties::attribute(['background-color' => 'red']);
    }
}
